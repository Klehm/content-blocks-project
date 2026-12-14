<?php

declare(strict_types=1);

namespace ContentBlocks\Rendering;

use ContentBlocks\BlockType\BlockAssets;
use ContentBlocks\BlockType\BlockAssetsInterface;
use ContentBlocks\BlockType\BlockCategoryRegistry;
use ContentBlocks\BlockType\BlockTypeRegistry;
use ContentBlocks\BlockType\UncachedBlockInterface;
use ContentBlocks\Builder\BuilderStructureResolverInterface;
use ContentBlocks\Builder\ConfiguredBuilderStructureResolver;
use ContentBlocks\Doctrine\ContentAreaTreeLoader;
use ContentBlocks\Entity\Block;
use ContentBlocks\Entity\Column;
use ContentBlocks\Entity\ContentArea;
use ContentBlocks\Entity\Section;
use ContentBlocks\Section\ColumnSettings;
use ContentBlocks\Section\SectionDecoratorCollection;
use ContentBlocks\Section\SectionDisplay;
use ContentBlocks\Section\SectionGutter;
use ContentBlocks\Section\SectionSettingsDefaults;
use ContentBlocks\Section\SectionStyleRegistry;
use ContentBlocks\Section\SectionTabs;
use ContentBlocks\Section\SectionWidth;
use ContentBlocks\Section\StylingColumnDecorator;
use ContentBlocks\Section\TabStyleRegistry;
use ContentBlocks\Security\AccessCheckerInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/**
 * Renders a ContentArea for the front-end. PUBLIC serves the published state
 * and nothing else; PREVIEW merges the draft in.
 *
 * @see docs/internals/rendering.md#what-each-mode-renders
 */
final class BlockRenderer implements BlockRendererInterface
{
    private const RENDER_TEMPLATE = '@ContentBlocks/render/content_area.html.twig';
    private const BLOCK_TEMPLATE = '@ContentBlocks/render/block.html.twig';
    private const SECTION_TEMPLATE = '@ContentBlocks/render/section.html.twig';

    private readonly RenderTree $tree;

    public function __construct(
        private readonly Environment $twig,
        private readonly RequestStack $requestStack,
        private readonly AccessCheckerInterface $accessChecker,
        private readonly BlockTypeRegistry $blockTypeRegistry,
        private readonly SectionDecoratorCollection $sectionDecorators,
        SectionSettingsDefaults $settingsDefaults,
        SectionStyleRegistry $styleRegistry,
        private readonly TranslatorInterface $translator,
        private readonly \ContentBlocks\Block\BlockDecoratorCollection $blockDecorators,
        private readonly \ContentBlocks\Block\BlockDataDefaults $blockDataDefaults,
        private readonly BlockDataResolverCollection $blockDataResolvers,
        private readonly ColumnSettingsResolverCollection $columnSettingsResolvers = new ColumnSettingsResolverCollection(),
        private readonly BuilderStructureResolverInterface $structure = new ConfiguredBuilderStructureResolver(),
        private readonly BlockAssetUrls $assetUrls = new BlockAssetUrls(),
        private readonly BlockCategoryRegistry $categories = new BlockCategoryRegistry(),
        private readonly ?string $sectionGutter = null,
        private readonly TabStyleRegistry $tabStyles = new TabStyleRegistry(),
        private readonly SectionSettingsResolverCollection $sectionSettingsResolvers = new SectionSettingsResolverCollection(),
        private readonly StylingColumnDecorator $columnStyling = new StylingColumnDecorator(),
        private readonly ?ContentAreaTreeLoader $treeLoader = null,
        private readonly int $defaultMaxWidth = 1320,
        private readonly string $defaultWidthMode = 'full',
    ) {
        $this->tree = new RenderTree($styleRegistry, $settingsDefaults);
    }

    public function render(ContentArea $area, ?RenderContext $context = null): string
    {
        $context = $this->materialize($context, fn () => $this->resolveMode($area));
        $mode = $context->mode;
        $this->treeLoader?->load($area);
        $sections = $this->buildSectionTree($area, $context, $ordered);

        [$blockTypes, $blockCategories] = $mode === RenderMode::PREVIEW ? $this->picker() : [[], []];

        return $this->twig->render(self::RENDER_TEMPLATE, [
            'mode' => $mode,
            'sections' => $sections,
            'items' => $this->tabGroups($this->chromeEnabled($mode)
                ? $sections
                : array_values(array_filter($sections, static fn (array $s): bool => !$s['deleted']))),
            'blockTypes' => $blockTypes,
            'blockCategories' => $blockCategories,
            'chrome' => $this->chromeEnabled($mode),
            'blockAssets' => $this->assetUrls->collect(self::declaredAssets($sections)),
            'ordered' => $ordered,
            'structure' => $this->structure->forArea($area)->toArray(),
            'gutter' => $this->sectionGutter !== null && SectionGutter::isValid($this->sectionGutter)
                ? $this->sectionGutter
                : null,
        ]);
    }

    /**
     * Sections grouped into tab groups, each with its {@see TabStyle}.
     *
     * @param list<array<string, mixed>> $sections
     *
     * @return list<array<string, mixed>>
     */
    private function tabGroups(array $sections): array
    {
        $items = SectionTabs::group($sections);
        foreach ($items as $i => $item) {
            if (isset($item['tabs'])) {
                $first = $item['tabs']['sections'][0]['tab'] ?? [];
                $items[$i]['tabs']['style'] = $this->tabStyles->resolve($first['style'] ?? null);
                $items[$i]['tabs']['maxWidth'] = self::groupMaxWidth($item['tabs']['sections']);
            }
        }

        return $items;
    }

    /**
     * A group is as wide as its first live tab: the nav aligns on its row.
     *
     * @param list<array<string, mixed>> $sections
     */
    private static function groupMaxWidth(array $sections): ?int
    {
        foreach ($sections as $section) {
            if (($section['deleted'] ?? false) !== true) {
                return $section['maxWidth'] ?? null;
            }
        }

        return null;
    }

    /**
     * A fragment the preview inserts in place carries its block's assets, for
     * the overlay to link. A full page links them once, at page level.
     *
     * @see docs/internals/rendering.md#css-and-js-a-block-declares
     *
     * @param array<string, mixed> $block
     *
     * @return array<string, mixed>
     */
    private function withFragmentAssets(array $block, RenderContext $context): array
    {
        if ($block['assets'] !== null && $context->mode === RenderMode::PREVIEW) {
            $block['assetUrls'] = $this->assetUrls->collect([$block['assets']]);
        }

        return $block;
    }

    /**
     * What the blocks of a rendered tree declared, in page order.
     *
     * @param list<array<string, mixed>> $sections
     *
     * @return \Generator<BlockAssets>
     */
    private static function declaredAssets(array $sections): \Generator
    {
        foreach ($sections as $section) {
            foreach ($section['columns'] as $column) {
                foreach ($column['blocks'] as $block) {
                    if ($block['assets'] !== null) {
                        yield $block['assets'];
                    }
                }
            }
        }
    }

    /**
     * The picker's tiles, ordered by group then registration, and the groups
     * that hold at least one of them.
     *
     * @return array{
     *     list<array{
     *         type: string,
     *         label: string,
     *         icon: ?string,
     *         category: string,
     *     }>,
     *     list<array{name: string, label: string}>,
     * }
     */
    private function picker(): array
    {
        $this->categories->assertAssignments(array_keys($this->blockTypeRegistry->all()));
        $order = array_flip(array_keys($this->categories->all()));

        $tiles = [];
        foreach ($this->blockTypeRegistry->all() as $type => $blockType) {
            $label = $blockType->getLabel();
            $tiles[] = [
                'type' => $type,
                'label' => $label instanceof TranslatableInterface
                    ? $label->trans($this->translator)
                    : $this->translator->trans((string) $label),
                // Inline SVG markup or null; the overlay supplies a
                // generic fallback glyph when null.
                'icon' => $blockType->getIcon(),
                'category' => $this->categories->categoryOf(
                    $type,
                    $this->blockTypeRegistry->getCategory($type),
                ),
            ];
        }
        // usort is stable: registration order holds within a group.
        usort($tiles, static fn (array $a, array $b): int => $order[$a['category']] <=> $order[$b['category']]);

        $groups = [];
        foreach (array_unique(array_column($tiles, 'category')) as $name) {
            $groups[] = [
                'name' => $name,
                'label' => $this->translator->trans($this->categories->all()[$name], [], 'content_blocks'),
            ];
        }

        return [$tiles, $groups];
    }

    /**
     * Only ever true in PREVIEW, where it is opt-out via
     * {@see BlockRendererInterface::CHROME_QUERY_PARAM}.
     *
     * @see docs/internals/rendering.md#why-chrome-is-a-separate-flag-from-mode
     */
    private function chromeEnabled(?RenderMode $mode): bool
    {
        if ($mode !== RenderMode::PREVIEW) {
            return false;
        }

        return $this->requestStack->getCurrentRequest()?->query->get(self::CHROME_QUERY_PARAM) !== '0';
    }

    public function resolveMode(ContentArea $area): RenderMode
    {
        $request = $this->requestStack->getCurrentRequest();

        if ($request === null) {
            return RenderMode::PUBLIC;
        }

        if ($request->query->get(self::QUERY_PARAM) !== '1') {
            return RenderMode::PUBLIC;
        }

        if (!$this->accessChecker->canEdit($area)) {
            return RenderMode::PUBLIC;
        }

        return RenderMode::PREVIEW;
    }

    /**
     * Pins the mode so everything downstream sees a concrete value. $fallback
     * runs only when the caller left it open.
     *
     * @see docs/internals/rendering.md#why-the-pipeline-takes-a-context-object
     */
    private function materialize(?RenderContext $context, callable $fallback): RenderContext
    {
        $context ??= new RenderContext();

        return $context->mode !== null ? $context : $context->withMode($fallback());
    }

    /**
     * One block in isolation, through the same wrapper a full area render
     * uses, so the builder can hot-swap it byte-for-byte.
     *
     * @see docs/internals/rendering.md#replacing-the-renderer-itself
     */
    public function renderBlock(Block $block, ?RenderContext $context = null): string
    {
        $context = $this->materialize($context, fn () => RenderMode::PREVIEW);
        $column = $block->getColumn();
        $siblings = $column !== null ? $this->sortedBlocks($column, $context) : [$block];
        $index = array_search($block, $siblings, true);
        $order = $this->orderVariables($siblings, $context)[$index === false ? -1 : $index] ?? [];
        $section = $column?->getSection();
        $lead = $section !== null && $this->isLeadSection($section, $context);
        $viewModel = $this->withFragmentAssets($this->buildBlockViewModel($block, $context, false, $lead), $context);
        $viewModel['inlineStyle'] .= ViewportOrder::styleString($order);

        return $this->twig->render(self::BLOCK_TEMPLATE, [
            'block' => $viewModel,
            'isPreview' => $context->mode === RenderMode::PREVIEW,
        ]);
    }

    /**
     * What a block's view prints inside its wrapper, alone: the render cache
     * refills an uncached block with it.
     *
     * @see docs/internals/rendering.md#the-render-cache
     *
     * @internal
     */
    public function renderBlockView(Block $block, RenderContext $context): string
    {
        $context = $this->materialize($context, fn () => RenderMode::PUBLIC);
        $section = $block->getColumn()?->getSection();
        $lead = $section !== null && $this->isLeadSection($section, $context);
        $viewModel = $this->buildBlockViewModel($block, $context, false, $lead);
        if ($viewModel['viewTemplate'] === null) {
            return '';
        }

        return $this->twig->render($viewModel['viewTemplate'], [
            'data' => $viewModel['data'],
            'block_id' => $viewModel['id'],
            'block' => $viewModel['view'],
            'context' => $viewModel['context'],
        ]);
    }

    /**
     * One section in isolation. The builder copies only the wrapper
     * attributes back, leaving the inner blocks and their JS state alone.
     *
     * @see docs/internals/rendering.md#replacing-the-renderer-itself
     */
    public function renderSection(Section $section, ?RenderContext $context = null): string
    {
        $context = $this->materialize($context, fn () => RenderMode::PREVIEW);
        $area = $section->getContentArea();
        $siblings = $area !== null ? $this->sortedSections($area, $context) : [$section];
        $index = array_search($section, $siblings, true);
        $order = $this->orderVariables($siblings, $context)[$index === false ? -1 : $index] ?? [];
        $viewModel = $this->buildSectionViewModel($section, $context, null, $this->isLeadSection($section, $context));
        foreach ($viewModel['columns'] as $c => $column) {
            foreach ($column['blocks'] as $b => $block) {
                $viewModel['columns'][$c]['blocks'][$b] = $this->withFragmentAssets($block, $context);
            }
        }
        $viewModel['inlineStyle'] .= ViewportOrder::styleString($order);

        return $this->twig->render(self::SECTION_TEMPLATE, [
            'section' => $viewModel,
            'isPreview' => $context->mode === RenderMode::PREVIEW,
            'chrome' => $this->chromeEnabled($context->mode),
            'handle' => $area === null || $this->structure->forArea($area)->showsSections(),
        ]);
    }

    /**
     * @return list<array{
     *     id: ?int,
     *     layout: string,
     *     deleted: bool,
     *     columns: list<array<string, mixed>>,
     * }>
     *
     * @param-out bool $ordered whether a section carries an order variable
     */
    private function buildSectionTree(ContentArea $area, RenderContext $context, ?bool &$ordered = null): array
    {
        $sections = $this->sortedSections($area, $context);
        $buckets = $context->mode === RenderMode::PUBLIC ? $this->publishedColumnBuckets($area) : [];
        $order = $this->orderVariables($sections, $context);
        $ordered = array_filter($order) !== [];

        $lead = $this->leadSection($sections, $context);
        $out = [];
        $ids = [];
        foreach ($sections as $i => $section) {
            $viewModel = $this->buildSectionViewModel($section, $context, $buckets, $section === $lead);
            $viewModel['inlineStyle'] .= ViewportOrder::styleString($order[$i]);
            // One element per id: a duplicated section keeps its anchor.
            $id = $viewModel['extraAttributes']['id'] ?? null;
            if ($id !== null && ($viewModel['deleted'] || isset($ids[$id]))) {
                unset($viewModel['extraAttributes']['id']);
            } elseif ($id !== null) {
                $ids[$id] = true;
            }
            $out[] = $viewModel;
        }

        return $out;
    }

    /**
     * The sections a mode renders, in its order.
     *
     * @return list<Section>
     */
    private function sortedSections(ContentArea $area, RenderContext $context): array
    {
        return $this->tree->sections($area, $context->mode ?? RenderMode::PUBLIC);
    }

    /**
     * The first section the page shows, whose images should load at once.
     *
     * @see docs/internals/rendering.md#the-first-section-loads-its-images-first
     *
     * @param list<Section> $sections in rendered order
     */
    private function leadSection(array $sections, RenderContext $context): ?Section
    {
        foreach ($sections as $section) {
            if (!($context->mode === RenderMode::PREVIEW && $section->isDeleted())) {
                return $section;
            }
        }

        return null;
    }

    private function isLeadSection(Section $section, RenderContext $context): bool
    {
        $area = $section->getContentArea();
        $sections = $area !== null ? $this->sortedSections($area, $context) : [$section];

        return $this->leadSection($sections, $context) === $section;
    }

    /**
     * `--cb-order-*` per sibling, from the ranks the mode reads.
     *
     * @see docs/internals/rendering.md#order-per-viewport
     *
     * @param list<Section>|list<Block> $siblings in rendered order
     *
     * @return list<array<string, string>>
     */
    private function orderVariables(array $siblings, RenderContext $context): array
    {
        return ViewportOrder::variables($this->tree->ranks($siblings, $context->mode ?? RenderMode::PUBLIC));
    }

    /** @return array<int, list<Block>> */
    private function publishedColumnBuckets(ContentArea $area): array
    {
        return $this->tree->publishedColumnBuckets($area);
    }

    /**
     * Builds the template view-model for a single section, shared by the area
     * render and renderSection so a hot-reloaded section is byte-identical.
     *
     * @param array<int, list<Block>>|null $buckets
     *
     * @return array{
     *     id: ?int,
     *     layout: string,
     *     display: string,
     *     displays: array{desktop: string, tablet: string, mobile: string},
     *     accordion: array{single: bool, collapsed: bool},
     *     slider: array{
     *         controls: string,
     *         autoplay: int,
     *         loop: bool,
     *         continuous?: int,
     *     }|null,
     *     deleted: bool,
     *     tab: array{
     *         title: ?string,
     *         subtitle: ?string,
     *         icon: ?string,
     *         newGroup: bool,
     *         style: ?string,
     *         settings: array<string, mixed>,
     *     }|null,
     *     extraClasses: string,
     *     inlineStyle: string,
     *     extraAttributes: array<string, string>,
     *     maxWidth: ?int,
     *     leadImage: ?string,
     *     columns: list<array<string, mixed>>,
     * }
     */
    private function buildSectionViewModel(Section $section, RenderContext $context, ?array $buckets = null, bool $lead = false): array
    {
        // Standalone entry point (renderSection): resolve the area's moved
        // blocks ourselves. Inside a full area render the caller already did.
        if ($buckets === null) {
            $area = $context->mode === RenderMode::PUBLIC ? $section->getContentArea() : null;
            $this->treeLoader?->load($area);
            $buckets = $area !== null ? $this->publishedColumnBuckets($area) : [];
        }

        // `deleted` is a draft flag and the templates prune a flagged subtree
        // whenever they render chromeless — in PUBLIC that would be the leak.
        $sectionDeleted = $context->mode === RenderMode::PREVIEW && $section->isDeleted();
        $settings = $this->sectionSettingsResolvers->resolve(
            $section,
            $context,
            $this->tree->sectionSettings($section, $context->mode ?? RenderMode::PUBLIC),
        );
        $decoration = $this->sectionDecorators->decorate($settings, $section);
        $displays = SectionDisplay::resolve($settings);

        return [
            'id' => $section->getId(),
            'layout' => $section->getLayout(),
            'display' => $displays['desktop'],
            'displays' => $displays,
            'accordion' => SectionDisplay::accordionOptions($settings),
            'slider' => \in_array(SectionDisplay::SLIDER, $displays, true)
                ? SectionDisplay::sliderOptions($settings)
                : null,
            'deleted' => $sectionDeleted,
            'tab' => SectionTabs::fromSettings($settings),
            'extraClasses' => $decoration->classString(),
            'inlineStyle' => $decoration->styleString(),
            'extraAttributes' => $decoration->attributes,
            'maxWidth' => SectionWidth::maxWidth($settings, $this->defaultMaxWidth, $this->defaultWidthMode),
            'leadImage' => $lead ? self::backgroundImageUrl($decoration->inlineStyles) : null,
            'columns' => $this->buildColumnTree($section, $context, $sectionDeleted, $settings['columnWidths'] ?? null, $buckets, $lead),
        ];
    }

    /**
     * The URL in the section's `--cb-s-bg-img`, already escaped for a URL.
     *
     * @param array<string, string> $styles
     */
    private static function backgroundImageUrl(array $styles): ?string
    {
        $value = $styles['--cb-s-bg-img'] ?? null;

        return \is_string($value) && preg_match('/^url\("([^"]+)"\)$/', $value, $m) === 1 ? $m[1] : null;
    }

    /**
     * @param mixed                  $columnWidths Raw `columnWidths` setting: a
     *      CSV like "40,60", or null for equal widths. Applied as flex weights
     *      only when it parses to one positive integer per column.
     * @param array<int, list<Block>> $buckets
     *
     * @return list<array{
     *     id: ?int,
     *     preset: string,
     *     label: ?string,
     *     deleted: bool,
     *     width: ?int,
     *     styled: bool,
     *     extraClasses: string,
     *     inlineStyle: string,
     *     blocks: list<array<string, mixed>>,
     * }>
     */
    private function buildColumnTree(Section $section, RenderContext $context, bool $parentDeleted, mixed $columnWidths = null, array $buckets = [], bool $lead = false): array
    {
        $columns = $this->tree->columns($section, $context->mode ?? RenderMode::PUBLIC);
        $widths = RenderTree::columnWidths($columnWidths, \count($columns));

        $out = [];
        foreach ($columns as $i => $column) {
            $columnDeleted = $parentDeleted || ($context->mode === RenderMode::PREVIEW && $column->isDeleted());
            $preferDraft = $context->mode === RenderMode::PREVIEW;
            $columnSettings = $this->columnSettingsResolvers->resolve(
                $column,
                $context,
                $column->getEffectiveSettings($preferDraft),
            );
            $preset = $column->getEffectivePreset($preferDraft);
            $decoration = $this->columnStyling->decorate(ColumnSettings::styling($columnSettings), $preset);
            $out[] = [
                'id' => $column->getId(),
                'preset' => $preset,
                'label' => ColumnSettings::label($columnSettings),
                'deleted' => $columnDeleted,
                'width' => $widths[$i] ?? null,
                'styled' => \in_array(StylingColumnDecorator::STYLED, $decoration->classes, true),
                'extraClasses' => $decoration->classString(),
                'inlineStyle' => $decoration->styleString(),
                'blocks' => $this->buildBlockList($column, $context, $columnDeleted, $buckets, $lead),
            ];
        }

        return $out;
    }

    /**
     * @param array<int, list<Block>> $buckets
     *
     * @return list<array{
     *     id: ?int,
     *     type: string,
     *     data: array<string, mixed>,
     *     viewTemplate: ?string,
     *     deleted: bool,
     * }>
     */
    private function buildBlockList(Column $column, RenderContext $context, bool $parentDeleted, array $buckets = [], bool $lead = false): array
    {
        $blocks = $this->sortedBlocks($column, $context, $buckets);
        $order = $this->orderVariables($blocks, $context);

        $out = [];
        foreach ($blocks as $i => $block) {
            $viewModel = $this->buildBlockViewModel($block, $context, $parentDeleted, $lead);
            $viewModel['inlineStyle'] .= ViewportOrder::styleString($order[$i]);
            $out[] = $viewModel;
        }

        return $out;
    }

    /**
     * The blocks a mode renders in a column, in its order.
     *
     * @param array<int, list<Block>> $buckets
     *
     * @return list<Block>
     */
    private function sortedBlocks(Column $column, RenderContext $context, ?array $buckets = null): array
    {
        return $this->tree->blocks($column, $context->mode ?? RenderMode::PUBLIC, $buckets);
    }

    /**
     * Shared by the full area render and the single-block one, so a
     * hot-swapped block is byte-for-byte its in-page form.
     *
     * @return array{
     *     id: ?int,
     *     type: string,
     *     data: array<string, mixed>,
     *     viewTemplate: ?string,
     *     deleted: bool,
     *     extraClasses: string,
     *     inlineStyle: string,
     *     extraAttributes: array<string, string>,
     *     view: BlockView,
     *     context: RenderContext,
     *     assets: ?BlockAssets,
     *     assetUrls: ?array<string, list<string>>,
     *     uncached: bool,
     * }
     */
    private function buildBlockViewModel(Block $block, RenderContext $context, bool $parentDeleted, bool $lead = false): array
    {
        $blockType = $this->blockTypeRegistry->has($block->getType())
            ? $this->blockTypeRegistry->get($block->getType())
            : null;

        // The draft-or-published rule lives in CoreBlockDataResolver, first in
        // the pipeline; a host resolver refines what it produced.
        $data = $this->blockDataResolvers->resolve($block, $context);

        // Decoration sees the trimmed payload; the block type's view
        // template still receives the original $data.
        $decorationData = $this->blockDataDefaults->withoutDefaults($data);
        $decoration = $this->blockDecorators->decorate($decorationData, $block);
        $assets = $blockType instanceof BlockAssetsInterface ? $blockType->assets($data) : null;
        $assets = $assets?->isEmpty() ? null : $assets;

        return [
            'id' => $block->getId(),
            'type' => $block->getType(),
            'data' => $data,
            'viewTemplate' => $blockType?->getViewTemplate(),
            'deleted' => $parentDeleted || ($context->mode === RenderMode::PREVIEW && $block->isDeleted()),
            'extraClasses' => $decoration->classString(),
            'inlineStyle' => $decoration->styleString(),
            'extraAttributes' => $decoration->attributes,
            'view' => new BlockView($block->getId(), $block->getType(), $lead),
            'context' => $this->viewContext($context),
            'assets' => $assets,
            // Set on fragments only: see withFragmentAssets().
            'assetUrls' => null,
            'uncached' => $context->markUncached && $context->mode === RenderMode::PUBLIC
                && $blockType instanceof UncachedBlockInterface,
        ];
    }

    /**
     * The context a block view reads: the locale the page is rendered in,
     * which the request decides when the caller left it open.
     */
    private function viewContext(RenderContext $context): RenderContext
    {
        if ($context->locale !== null) {
            return $context;
        }

        $locale = $this->requestStack->getCurrentRequest()?->getLocale();

        return $locale === null ? $context : $context->withLocale($locale);
    }
}
