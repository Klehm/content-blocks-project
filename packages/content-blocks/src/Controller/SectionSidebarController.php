<?php

declare(strict_types=1);

namespace ContentBlocks\Controller;

use ContentBlocks\Builder\BuilderStructureResolverInterface;
use ContentBlocks\Builder\ConfiguredBuilderStructureResolver;
use ContentBlocks\Builder\StructureRefusal;
use ContentBlocks\Content\DraftOrder;
use ContentBlocks\Entity\Column;
use ContentBlocks\Entity\Section;
use ContentBlocks\Event\AfterSectionSaveEvent;
use ContentBlocks\Event\BeforeSectionSaveEvent;
use ContentBlocks\Form\Type\SectionSettingsType;
use ContentBlocks\Form\Type\Styling\ColumnStylesType;
use ContentBlocks\History\ActionJournal;
use ContentBlocks\History\JournalScope;
use ContentBlocks\Rendering\BlockRendererInterface;
use ContentBlocks\Rendering\RenderContext;
use ContentBlocks\Rendering\ViewportOrder;
use ContentBlocks\Section\ColumnSettings;
use ContentBlocks\Section\SectionDisplay;
use ContentBlocks\Section\SectionSettingsDefaults;
use ContentBlocks\Section\SectionStyleRegistry;
use ContentBlocks\Section\SectionTabs;
use ContentBlocks\Security\AccessCheckerInterface;
use ContentBlocks\Security\ContentBlocksAccessDeniedException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Twig\Environment;

/**
 * The section settings form: GET renders it, POST saves to `draft_settings`
 * and answers 204, or re-renders with errors and 422.
 *
 * @see docs/internals/forms.md#why-untouched-fields-are-pruned-on-save
 *
 * @internal the routes are the contract, not this class
 */
final class SectionSidebarController
{
    use CsrfProtectedTrait;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly AccessCheckerInterface $accessChecker,
        private readonly FormFactoryInterface $formFactory,
        private readonly Environment $twig,
        private readonly CsrfTokenManagerInterface $csrfTokenManager,
        private readonly SectionSettingsDefaults $settingsDefaults,
        private readonly SectionStyleRegistry $styleRegistry,
        private readonly ActionJournal $journal,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly bool $sectionStyling = true,
        private readonly BuilderStructureResolverInterface $structure = new ConfiguredBuilderStructureResolver(),
        private readonly ?EventDispatcherInterface $events = null,
        private readonly ?BlockRendererInterface $previewRenderer = null,
    ) {
    }

    private function getCsrfTokenManager(): CsrfTokenManagerInterface
    {
        return $this->csrfTokenManager;
    }

    #[Route(
        '/section/{id}/settings',
        name: 'content_blocks_section_settings',
        methods: ['GET', 'POST'],
        requirements: ['id' => '\d+'],
    )]
    public function settings(int $id, Request $request): Response
    {
        $section = $this->em->find(Section::class, $id);
        if (!$section) {
            return new Response('', 404);
        }

        $area = $section->getContentArea();
        if (!$area || !$this->accessChecker->canEdit($area)) {
            throw new ContentBlocksAccessDeniedException();
        }
        $structure = $this->structure->forArea($area);
        if (!$structure->showsSections()) {
            return StructureRefusal::response();
        }

        // Three layers, rightmost winning per key:
        //   defaults <- preset settings <- the section's saved settings.
        $current = $section->getEffectiveSettings(preferDraft: true);
        $initial = array_replace_recursive(
            $this->settingsDefaults->get(),
            $this->presetSettings($current),
            $current,
        );

        // Sections predating the switch carry styling but no flag; treat them
        // as customized so their values survive the next save.
        $initial['stylingCustom'] ??= ($current['styling'] ?? []) !== [];

        // Live columns, in draft order: the widths control, the column list
        // and its add/remove buttons all read this.
        $columns = [];
        $live = array_filter($section->getColumns()->toArray(), static fn (Column $c): bool => !$c->isDeleted());
        usort($live, static fn (Column $a, Column $b): int => $a->getPreviewPosition() <=> $b->getPreviewPosition());
        foreach ($live as $column) {
            $columns[] = [
                'id' => $column->getId(),
                'label' => ColumnSettings::label($column->getEffectiveSettings(preferDraft: true)),
            ];
            $initial[SectionSettingsType::COLUMN_STYLES][ColumnStylesType::PREFIX . $column->getId()]
                = ColumnSettings::styling($column->getEffectiveSettings(preferDraft: true));
        }
        $columnCount = \count($columns);

        $form = $this->formFactory->create(SectionSettingsType::class, $initial, [
            'action' => $this->urlGenerator->generate('content_blocks_section_settings', ['id' => $id]),
            'method' => 'POST',
            'column_count' => $columnCount,
            'include_styling' => $this->sectionStyling,
            'include_layout' => $structure->canEditColumns(),
            'tab_group' => $this->tabGroup($section),
            'column_styles' => $this->sectionStyling ? $columns : [],
        ]);

        if ($request->isMethod('POST')) {
            if ($error = $this->csrfFailureOrNull($request)) {
                return $error;
            }

            $form->handleRequest($request);
            if ($form->isSubmitted() && $form->isValid()) {
                /** @var array<string, mixed> $data */
                $data = $form->getData() ?? [];
                $columnStyles = $this->columnStyles($live, $data[SectionSettingsType::COLUMN_STYLES] ?? null);
                unset($data[SectionSettingsType::COLUMN_STYLES]);
                $data['columnWidths'] = $this->sanitizeColumnWidths($data['columnWidths'] ?? null, $columnCount);
                // Off drops the subtree, so a later preset change never fights
                // values persisted while the fields were hidden.
                if (($data['stylingCustom'] ?? false) !== true) {
                    unset($data['styling']);
                }
                $data = SectionDisplay::normalize($data);
                // The select always has a value: kept only on a tab.
                if (($data[SectionTabs::SETTING] ?? false) !== true) {
                    unset($data[SectionTabs::STYLE]);
                }
                // Not a form field: the ranks are written by a preview drag.
                unset($data[ViewportOrder::KEY]);
                if (isset($current[ViewportOrder::KEY])) {
                    $data[ViewportOrder::KEY] = $current[ViewportOrder::KEY];
                }
                $settings = $this->normalize($data);
                $before = $this->events?->dispatch(new BeforeSectionSaveEvent($section, $area, $settings));
                if ($before?->isRefused()) {
                    return EventRefusal::response($before);
                }

                // Coalesced per section: the sidebar autosaves, and a slider
                // dragged across its range must not be forty undo steps.
                $this->journal->record(
                    $area,
                    'section.settings',
                    $columnStyles === []
                        ? JournalScope::sectionSettings($section)
                        : JournalScope::sectionAndColumns($section),
                    function () use ($section, $settings, $columnStyles): void {
                        $section->setDraftSettings($settings);
                        foreach ($columnStyles as [$column, $columnSettings]) {
                            $column->setDraftSettings($columnSettings);
                        }
                        $this->em->flush();
                    },
                    'section.settings:' . $id,
                );
                $this->events?->dispatch(new AfterSectionSaveEvent($section, $area));

                $html = $this->previewMarkup($section);

                return $html === null
                    ? new Response('', 204)
                    : new JsonResponse(['hotReload' => true, 'html' => $html]);
            }

            // Fall through to re-render with errors.
            return new Response(
                $this->twig->render('@ContentBlocks/builder/sidebar_section.html.twig', [
                    'form' => $form->createView(),
                    'sectionId' => $id,
                    'columnCount' => $columnCount,
                    'columns' => $columns,
                    'maxColumns' => ColumnsController::MAX_COLUMNS,
            'editableColumns' => $structure->canEditColumns(),
                ]),
                Response::HTTP_UNPROCESSABLE_ENTITY,
            );
        }

        return new Response($this->twig->render('@ContentBlocks/builder/sidebar_section.html.twig', [
            'form' => $form->createView(),
            'sectionId' => $id,
            'columnCount' => $columnCount,
            'columns' => $columns,
            'maxColumns' => ColumnsController::MAX_COLUMNS,
            'editableColumns' => $structure->canEditColumns(),
        ]));
    }

    /**
     * The saved section as the preview shows it, so the builder patches it
     * without asking again. Null leaves it to the render endpoint.
     *
     * @see docs/internals/frontend.md#the-save-carries-the-preview-markup
     */
    private function previewMarkup(Section $section): ?string
    {
        try {
            return $this->previewRenderer?->renderSection($section, RenderContext::forPreview());
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Settings carried by the currently selected style preset, or [] when
     * no preset is selected / the preset is class-only.
     *
     * @param array<string, mixed> $current
     *
     * @return array<string, mixed>
     */
    private function presetSettings(array $current): array
    {
        $styleName = $current['styleName'] ?? null;
        if (!\is_string($styleName) || $styleName === '') {
            return [];
        }

        return $this->styleRegistry->get($styleName)->settings ?? [];
    }

    /**
     * The section's tab group in draft order, for the form to know whether it
     * owns the group's style.
     *
     * @return array{first: bool, style: ?string}|null
     */
    private function tabGroup(Section $section): ?array
    {
        $area = $section->getContentArea();
        $id = $section->getId();
        if ($area === null || $id === null) {
            return null;
        }
        $sections = array_map(static fn (Section $s): array => [
            'id' => $s->getId(),
            'deleted' => false,
            'tab' => SectionTabs::fromSettings($s->getEffectiveSettings(preferDraft: true)),
        ], DraftOrder::sections($area));
        $group = SectionTabs::groupOf($sections, $id);

        return $group === null ? null : ['first' => $group['first'] === $id, 'style' => $group['style']];
    }

    /**
     * Kept only when it is exactly $columnCount positive integers summing to
     * 100; anything else drops to equal widths. Guards against forged posts.
     */
    private function sanitizeColumnWidths(mixed $value, int $columnCount): ?string
    {
        if (!\is_string($value) || $value === '' || $columnCount < 2) {
            return null;
        }

        $parts = explode(',', $value);
        if (\count($parts) !== $columnCount) {
            return null;
        }

        $sum = 0;
        $clean = [];
        foreach ($parts as $part) {
            $part = trim($part);
            if ($part === '' || !ctype_digit($part)) {
                return null;
            }
            $n = (int) $part;
            if ($n < 1 || $n > 99) {
                return null;
            }
            $sum += $n;
            $clean[] = (string) $n;
        }

        if ($sum !== 100) {
            return null;
        }

        return implode(',', $clean);
    }

    /**
     * The columns whose settings this save changes, with their new settings.
     * Unchanged ones are left alone, so they do not turn unpublished.
     *
     * @param list<Column> $live
     *
     * @return list<array{Column, array<string, mixed>}>
     */
    private function columnStyles(array $live, mixed $submitted): array
    {
        if (!\is_array($submitted)) {
            return [];
        }
        $out = [];
        foreach ($live as $column) {
            $styling = $submitted[ColumnStylesType::PREFIX . $column->getId()] ?? null;
            if (!\is_array($styling)) {
                continue;
            }
            $current = $column->getEffectiveSettings(preferDraft: true);
            $next = ColumnSettings::sanitize(
                [ColumnSettings::STYLING => $this->normalize($styling)] + $current,
            );
            if ($next != ColumnSettings::sanitize($current)) {
                $out[] = [$column, $next];
            }
        }

        return $out;
    }

    /**
     * Recursively drops empty and default-off leaves so the JSON carries only
     * what the user set. `0` is meaningful (zero padding) and survives.
     *
     * @see docs/internals/forms.md#why-untouched-fields-are-pruned-on-save
     *
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    private function normalize(array $data): array
    {
        $out = [];
        foreach ($data as $key => $value) {
            if (\is_array($value)) {
                $value = $this->normalize($value);
            }
            if ($value === null || $value === '' || $value === false || $value === []) {
                continue;
            }
            $out[$key] = $value;
        }

        return $out;
    }
}
