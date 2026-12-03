<?php

declare(strict_types=1);

namespace ContentBlocks\I18n\Controller;

use ContentBlocks\Entity\Block;
use ContentBlocks\Entity\Column;
use ContentBlocks\Entity\ContentArea;
use ContentBlocks\Entity\Section;
use ContentBlocks\I18n\Lifecycle\TranslationDrafts;
use ContentBlocks\I18n\Locale\TranslationLocales;
use ContentBlocks\I18n\Progress\BlockTranslationView;
use ContentBlocks\I18n\Progress\ColumnTranslationView;
use ContentBlocks\I18n\Progress\SectionTranslationView;
use ContentBlocks\I18n\Progress\TranslationInspector;
use ContentBlocks\I18n\Progress\TranslationProgress;
use ContentBlocks\I18n\Storage\TranslationWriter;
use ContentBlocks\Security\AccessCheckerInterface;
use ContentBlocks\Security\ContentBlocksAccessDeniedException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/**
 * The read/write API the workbench runs on. The payload is flat and
 * UI-agnostic, so it backs a script as readily as the shipped layout.
 *
 * @see docs/internals/i18n.md#the-workbench-is-a-page-not-a-panel
 */
final class WorkbenchController
{
    private const CSRF_TOKEN_ID = 'content_blocks';

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly AccessCheckerInterface $accessChecker,
        private readonly TranslationInspector $inspector,
        private readonly TranslationWriter $writer,
        private readonly TranslationLocales $locales,
        private readonly CsrfTokenManagerInterface $csrfTokenManager,
        private readonly ?TranslationDrafts $drafts = null,
    ) {
    }

    /**
     * The configured locale set plus this area's per-locale progress — what a
     * language switcher needs to render "DE 40%" before anyone opens it.
     */
    #[Route('/area/{id}/locales', name: 'content_blocks_i18n_area_locales', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function locales(int $id): JsonResponse
    {
        $area = $this->area($id);

        if ($area instanceof JsonResponse) {
            return $area;
        }

        $progress = $this->inspector->progressMatrix($area);

        return new JsonResponse([
            'source' => $this->locales->getSourceLocale(),
            'locales' => array_map(
                fn (array $locale): array => $locale + [
                    'progress' => isset($progress[$locale['code']]) ? $progress[$locale['code']]->toArray() : null,
                ],
                $this->locales->toArray(),
            ),
        ]);
    }

    /**
     * The whole workbench in one request, so the editor tabs from field to
     * field with no round trip per row.
     *
     * @see docs/internals/i18n.md#the-workbench-is-a-page-not-a-panel
     */
    // `/fields/` in the path: `/area/{id}/{locale}` would be ambiguous with
    // `/area/{id}/locales` and resolve only by declaration order.
    #[Route('/area/{id}/fields/{locale}', name: 'content_blocks_i18n_area_fields', methods: ['GET'], requirements: ['id' => '\d+', 'locale' => '[A-Za-z0-9_-]+'])]
    public function areaFields(int $id, string $locale): JsonResponse
    {
        $area = $this->area($id);

        if ($area instanceof JsonResponse) {
            return $area;
        }

        if (!$this->locales->isTarget($locale)) {
            return new JsonResponse(['error' => 'unknown_locale'], Response::HTTP_NOT_FOUND);
        }

        $views = $this->inspector->inspectArea($area, $locale);
        $total = new TranslationProgress($locale);

        foreach ($views as $view) {
            $total = $total->plus($view->progress);
        }

        return new JsonResponse([
            'locale' => $locale,
            'source' => $this->locales->getSourceLocale(),
            'progress' => $total->toArray(),
            'blocks' => array_map(static fn (BlockTranslationView|ColumnTranslationView|SectionTranslationView $v): array => $v->toArray(), $views),
        ]);
    }

    /**
     * Body: `{"values": {"<path>": "<text>|null"}}`. **`null` clears**, `""`
     * stores a deliberate blank. Writes to the draft.
     *
     * @see docs/internals/i18n.md#null-clears-empty-string-stores
     */
    #[Route('/block/{id}/{locale}', name: 'content_blocks_i18n_block_save', methods: ['POST'], requirements: ['id' => '\d+', 'locale' => '[A-Za-z0-9_-]+'])]
    public function saveBlock(int $id, string $locale, Request $request): JsonResponse
    {
        $csrf = $this->csrfFailureOrNull($request);

        if ($csrf !== null) {
            return $csrf;
        }

        $block = $this->blockForWrite($id);

        if ($block instanceof JsonResponse) {
            return $block;
        }

        $payload = json_decode($request->getContent(), true);
        $values = \is_array($payload) ? ($payload['values'] ?? null) : null;

        if (!\is_array($values)) {
            return new JsonResponse(['error' => 'missing_values'], Response::HTTP_BAD_REQUEST);
        }

        // Refused before the writer: coercing an array or a number into text
        // would store nonsense under a valid path.
        $clean = [];

        foreach ($values as $path => $value) {
            if ($value !== null && !\is_string($value)) {
                return new JsonResponse(['error' => 'invalid_value', 'path' => (string) $path], Response::HTTP_BAD_REQUEST);
            }

            $clean[(string) $path] = $value;
        }

        $result = $this->writer->write($block, $locale, $clean);
        $this->em->flush();

        return new JsonResponse([
            'result' => $result->toArray(),
            'block' => $this->inspector->inspectBlock($block, $locale)?->toArray(),
            'localePending' => $this->localePending($block->getColumn()?->getSection()?->getContentArea(), $locale),
        ]);
    }

    /**
     * Re-stamps the source digest where the translation still says the right
     * thing. Body: `{"paths": [...]}`.
     *
     * @see docs/internals/i18n.md#the-digest-is-the-whole-mechanism
     */
    #[Route('/block/{id}/{locale}/approve', name: 'content_blocks_i18n_block_approve', methods: ['POST'], requirements: ['id' => '\d+', 'locale' => '[A-Za-z0-9_-]+'])]
    public function approve(int $id, string $locale, Request $request): JsonResponse
    {
        $csrf = $this->csrfFailureOrNull($request);

        if ($csrf !== null) {
            return $csrf;
        }

        $block = $this->blockForWrite($id);

        if ($block instanceof JsonResponse) {
            return $block;
        }

        $payload = json_decode($request->getContent(), true);
        $paths = \is_array($payload) ? ($payload['paths'] ?? null) : null;

        if (!\is_array($paths)) {
            return new JsonResponse(['error' => 'missing_paths'], Response::HTTP_BAD_REQUEST);
        }

        // array_values: a JSON object would otherwise arrive keyed, not a list.
        $result = $this->writer->markUpToDate($block, $locale, array_values(array_map(strval(...), $paths)));
        $this->em->flush();

        return new JsonResponse([
            'result' => $result->toArray(),
            'block' => $this->inspector->inspectBlock($block, $locale)?->toArray(),
            'localePending' => $this->localePending($block->getColumn()?->getSection()?->getContentArea(), $locale),
        ]);
    }

    /**
     * A column's tab title. Same body and answer as {@see self::saveBlock()};
     * the entry comes back under `block` so one client handles both.
     */
    #[Route('/column/{id}/{locale}', name: 'content_blocks_i18n_column_save', methods: ['POST'], requirements: ['id' => '\d+', 'locale' => '[A-Za-z0-9_-]+'])]
    public function saveColumn(int $id, string $locale, Request $request): JsonResponse
    {
        $csrf = $this->csrfFailureOrNull($request);

        if ($csrf !== null) {
            return $csrf;
        }

        $column = $this->columnForWrite($id);

        if ($column instanceof JsonResponse) {
            return $column;
        }

        $payload = json_decode($request->getContent(), true);
        $values = \is_array($payload) ? ($payload['values'] ?? null) : null;

        if (!\is_array($values)) {
            return new JsonResponse(['error' => 'missing_values'], Response::HTTP_BAD_REQUEST);
        }

        $clean = [];

        foreach ($values as $path => $value) {
            if ($value !== null && !\is_string($value)) {
                return new JsonResponse(['error' => 'invalid_value', 'path' => (string) $path], Response::HTTP_BAD_REQUEST);
            }

            $clean[(string) $path] = $value;
        }

        $result = $this->writer->writeColumn($column, $locale, $clean);
        $this->em->flush();

        return new JsonResponse([
            'result' => $result->toArray(),
            'block' => $this->inspector->inspectColumn($column, $locale)?->toArray(),
            'localePending' => $this->localePending($column->getSection()?->getContentArea(), $locale),
        ]);
    }

    #[Route('/column/{id}/{locale}/approve', name: 'content_blocks_i18n_column_approve', methods: ['POST'], requirements: ['id' => '\d+', 'locale' => '[A-Za-z0-9_-]+'])]
    public function approveColumn(int $id, string $locale, Request $request): JsonResponse
    {
        $csrf = $this->csrfFailureOrNull($request);

        if ($csrf !== null) {
            return $csrf;
        }

        $column = $this->columnForWrite($id);

        if ($column instanceof JsonResponse) {
            return $column;
        }

        $payload = json_decode($request->getContent(), true);
        $paths = \is_array($payload) ? ($payload['paths'] ?? null) : null;

        if (!\is_array($paths)) {
            return new JsonResponse(['error' => 'missing_paths'], Response::HTTP_BAD_REQUEST);
        }

        $result = $this->writer->markColumnUpToDate($column, $locale, array_values(array_map(strval(...), $paths)));
        $this->em->flush();

        return new JsonResponse([
            'result' => $result->toArray(),
            'block' => $this->inspector->inspectColumn($column, $locale)?->toArray(),
            'localePending' => $this->localePending($column->getSection()?->getContentArea(), $locale),
        ]);
    }

    /**
     * A section tab's title and subtitle. Same body and answer as
     * {@see self::saveColumn()}.
     */
    #[Route('/section/{id}/{locale}', name: 'content_blocks_i18n_section_save', methods: ['POST'], requirements: ['id' => '\d+', 'locale' => '[A-Za-z0-9_-]+'])]
    public function saveSection(int $id, string $locale, Request $request): JsonResponse
    {
        $csrf = $this->csrfFailureOrNull($request);

        if ($csrf !== null) {
            return $csrf;
        }

        $section = $this->sectionForWrite($id);

        if ($section instanceof JsonResponse) {
            return $section;
        }

        $payload = json_decode($request->getContent(), true);
        $values = \is_array($payload) ? ($payload['values'] ?? null) : null;

        if (!\is_array($values)) {
            return new JsonResponse(['error' => 'missing_values'], Response::HTTP_BAD_REQUEST);
        }

        $clean = [];

        foreach ($values as $path => $value) {
            if ($value !== null && !\is_string($value)) {
                return new JsonResponse(['error' => 'invalid_value', 'path' => (string) $path], Response::HTTP_BAD_REQUEST);
            }

            $clean[(string) $path] = $value;
        }

        $result = $this->writer->writeSection($section, $locale, $clean);
        $this->em->flush();

        return new JsonResponse([
            'result' => $result->toArray(),
            'block' => $this->inspector->inspectSection($section, $locale)?->toArray(),
            'localePending' => $this->localePending($section->getContentArea(), $locale),
        ]);
    }

    #[Route('/section/{id}/{locale}/approve', name: 'content_blocks_i18n_section_approve', methods: ['POST'], requirements: ['id' => '\d+', 'locale' => '[A-Za-z0-9_-]+'])]
    public function approveSection(int $id, string $locale, Request $request): JsonResponse
    {
        $csrf = $this->csrfFailureOrNull($request);

        if ($csrf !== null) {
            return $csrf;
        }

        $section = $this->sectionForWrite($id);

        if ($section instanceof JsonResponse) {
            return $section;
        }

        $payload = json_decode($request->getContent(), true);
        $paths = \is_array($payload) ? ($payload['paths'] ?? null) : null;

        if (!\is_array($paths)) {
            return new JsonResponse(['error' => 'missing_paths'], Response::HTTP_BAD_REQUEST);
        }

        $result = $this->writer->markSectionUpToDate($section, $locale, array_values(array_map(strval(...), $paths)));
        $this->em->flush();

        return new JsonResponse([
            'result' => $result->toArray(),
            'block' => $this->inspector->inspectSection($section, $locale)?->toArray(),
            'localePending' => $this->localePending($section->getContentArea(), $locale),
        ]);
    }

    /** Whether the workbench's Publish for this language has work to do. */
    private function localePending(?ContentArea $area, string $locale): bool
    {
        return $area !== null && ($this->drafts?->hasPending($area, $locale) ?? false);
    }

    private function area(int $id): ContentArea|JsonResponse
    {
        $area = $this->em->find(ContentArea::class, $id);

        if ($area === null) {
            return new JsonResponse(['error' => 'not_found'], Response::HTTP_NOT_FOUND);
        }

        if (!$this->accessChecker->canEdit($area)) {
            throw new ContentBlocksAccessDeniedException();
        }

        return $area;
    }

    /**
     * Authorizes against the block's **own** area, not one named in the
     * request, so a forged id fails `canEdit()` instead of writing elsewhere.
     */
    private function blockForWrite(int $id): Block|JsonResponse
    {
        $block = $this->em->find(Block::class, $id);

        if ($block === null) {
            return new JsonResponse(['error' => 'not_found'], Response::HTTP_NOT_FOUND);
        }

        $area = $block->getColumn()?->getSection()?->getContentArea();

        if ($area === null || !$this->accessChecker->canEdit($area)) {
            throw new ContentBlocksAccessDeniedException();
        }

        return $block;
    }

    /** Authorized against the column's own area, like a block. */
    private function columnForWrite(int $id): Column|JsonResponse
    {
        $column = $this->em->find(Column::class, $id);

        if ($column === null) {
            return new JsonResponse(['error' => 'not_found'], Response::HTTP_NOT_FOUND);
        }

        $area = $column->getSection()?->getContentArea();

        if ($area === null || !$this->accessChecker->canEdit($area)) {
            throw new ContentBlocksAccessDeniedException();
        }

        return $column;
    }

    /** Authorized against the section's own area, like a block. */
    private function sectionForWrite(int $id): Section|JsonResponse
    {
        $section = $this->em->find(Section::class, $id);

        if ($section === null) {
            return new JsonResponse(['error' => 'not_found'], Response::HTTP_NOT_FOUND);
        }

        $area = $section->getContentArea();

        if ($area === null || !$this->accessChecker->canEdit($area)) {
            throw new ContentBlocksAccessDeniedException();
        }

        return $section;
    }

    private function csrfFailureOrNull(Request $request): ?JsonResponse
    {
        $token = $request->headers->get('X-CSRF-Token', '');

        if (!$this->csrfTokenManager->isTokenValid(new CsrfToken(self::CSRF_TOKEN_ID, $token))) {
            return new JsonResponse(['error' => 'Invalid CSRF token'], Response::HTTP_FORBIDDEN);
        }

        return null;
    }
}
