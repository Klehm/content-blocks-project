<?php

declare(strict_types=1);

namespace ContentBlocks\Controller;

use ContentBlocks\BlockType\BlockTypeRegistry;
use ContentBlocks\Builder\AppendTarget;
use ContentBlocks\Builder\BuilderStructure;
use ContentBlocks\Builder\BuilderStructureResolverInterface;
use ContentBlocks\Builder\ConfiguredBuilderStructureResolver;
use ContentBlocks\Clipboard\BlockSnapshotSerializerInterface;
use ContentBlocks\Clipboard\ClipboardEnvelope;
use ContentBlocks\Clipboard\ClipboardPaster;
use ContentBlocks\Clipboard\IncompatibleClipboardVersionException;
use ContentBlocks\Clipboard\NoPasteTargetException;
use ContentBlocks\Clipboard\PasteResult;
use ContentBlocks\Clipboard\UnreadableClipboardException;
use ContentBlocks\Content\ContentManipulatorInterface;
use ContentBlocks\Content\DraftOrder;
use ContentBlocks\Entity\Block;
use ContentBlocks\Entity\Column;
use ContentBlocks\Entity\ContentArea;
use ContentBlocks\Entity\Section;
use ContentBlocks\Event\BeforeContentInsertEvent;
use ContentBlocks\Event\ContentInsertOrigin;
use ContentBlocks\Event\InsertedContent;
use ContentBlocks\History\ActionJournal;
use ContentBlocks\History\JournalScope;
use ContentBlocks\Rendering\BlockRendererInterface;
use ContentBlocks\Rendering\PreviewDependents;
use ContentBlocks\Rendering\PreviewHotReload;
use ContentBlocks\Rendering\RenderContext;
use ContentBlocks\Section\RestoredStructure;
use ContentBlocks\Section\SectionTabs;
use ContentBlocks\SectionTemplate\IncompatibleTemplateException;
use ContentBlocks\SectionTemplate\SectionTemplateSerializerInterface;
use ContentBlocks\SectionTemplate\UnsupportedTemplateFormatException;
use ContentBlocks\Security\AccessCheckerInterface;
use ContentBlocks\Security\ContentBlocksAccessDeniedException;
use ContentBlocks\Snapshot\SnapshotExtensions;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Copy and paste of a section or a block. Copy is a plain read; paste treats
 * its body as untrusted input and is gated on the **target** area.
 *
 * @see docs/internals/clipboard.md#why-the-clipboard-needs-a-replayer
 *
 * @internal the routes are the contract, not this class
 */
final class ClipboardController
{
    use CsrfProtectedTrait;

    /** A copied section weighs kilobytes; this is room, not a target. */
    private const MAX_BODY_BYTES = 5 * 1024 * 1024;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly AccessCheckerInterface $accessChecker,
        private readonly SectionTemplateSerializerInterface $sectionSerializer,
        private readonly BlockSnapshotSerializerInterface $blockSerializer,
        private readonly ClipboardPaster $paster,
        private readonly CsrfTokenManagerInterface $csrfTokenManager,
        private readonly ActionJournal $journal,
        private readonly int $contentVersion = 1,
        private readonly SnapshotExtensions $snapshots = new SnapshotExtensions(),
        private readonly BuilderStructureResolverInterface $structure = new ConfiguredBuilderStructureResolver(),
        private readonly ?ContentManipulatorInterface $content = null,
        private readonly ?EventDispatcherInterface $events = null,
        private readonly ?BlockRendererInterface $renderer = null,
        private readonly ?BlockTypeRegistry $blockTypes = null,
        private readonly ?PreviewDependents $dependents = null,
    ) {
    }

    private function getCsrfTokenManager(): CsrfTokenManagerInterface
    {
        return $this->csrfTokenManager;
    }

    #[Route(
        '/section/{id}/copy',
        name: 'content_blocks_clipboard_copy_section',
        methods: ['GET'],
        requirements: ['id' => '\d+'],
    )]
    public function copySection(int $id): JsonResponse
    {
        $section = $this->em->find(Section::class, $id);
        if (!$section) {
            return new JsonResponse(['error' => 'Section not found'], Response::HTTP_NOT_FOUND);
        }

        $area = $section->getContentArea();
        if (!$area || !$this->accessChecker->canEdit($area)) {
            throw new ContentBlocksAccessDeniedException();
        }

        $payload = $this->withExtensions(
            $this->sectionSerializer->serialize($section)->payload,
            $this->snapshots->captureSection($section),
        );

        return new JsonResponse($this->envelope(ClipboardEnvelope::SCOPE_SECTION, $payload));
    }

    #[Route(
        '/block/{id}/copy',
        name: 'content_blocks_clipboard_copy_block',
        methods: ['GET'],
        requirements: ['id' => '\d+'],
    )]
    public function copyBlock(int $id): JsonResponse
    {
        $block = $this->em->find(Block::class, $id);
        if (!$block) {
            return new JsonResponse(['error' => 'Block not found'], Response::HTTP_NOT_FOUND);
        }

        $area = $block->getColumn()?->getSection()?->getContentArea();
        if (!$area || !$this->accessChecker->canEdit($area)) {
            throw new ContentBlocksAccessDeniedException();
        }

        $payload = $this->withExtensions(
            $this->blockSerializer->serialize($block),
            $this->snapshots->captureBlock($block),
        );

        return new JsonResponse($this->envelope(ClipboardEnvelope::SCOPE_BLOCK, $payload));
    }

    /**
     * Body: `{ payload, targetSectionId?, targetBlockId? }` — the ids being
     * whatever the sidebar had selected, which is what answers *where*.
     *
     * @see docs/internals/clipboard.md#replay-and-placement
     */
    #[Route(
        '/area/{id}/paste',
        name: 'content_blocks_clipboard_paste',
        methods: ['POST'],
        requirements: ['id' => '\d+'],
    )]
    public function paste(int $id, Request $request): JsonResponse
    {
        if ($error = $this->csrfFailureOrNull($request)) {
            return $error;
        }

        $area = $this->em->find(ContentArea::class, $id);
        if (!$area) {
            return new JsonResponse(['error' => 'ContentArea not found'], Response::HTTP_NOT_FOUND);
        }
        if (!$this->accessChecker->canEdit($area)) {
            throw new ContentBlocksAccessDeniedException();
        }

        if (\strlen($request->getContent()) > self::MAX_BODY_BYTES) {
            return new JsonResponse(['error' => 'too_large'], Response::HTTP_REQUEST_ENTITY_TOO_LARGE);
        }

        $body = json_decode($request->getContent(), true);
        $raw = is_array($body) ? ($body['payload'] ?? null) : null;
        if (!is_array($raw)) {
            return $this->unreadable('payload');
        }

        try {
            $envelope = ClipboardEnvelope::fromArray($raw);
            $envelope->assertContentVersion($this->contentVersion);
        } catch (UnreadableClipboardException $e) {
            return $this->unreadable($e->getPart());
        } catch (IncompatibleClipboardVersionException $e) {
            return new JsonResponse([
                'error' => 'incompatible_content_version',
                'copiedVersion' => $e->getCopiedVersion(),
                'currentVersion' => $e->getCurrentVersion(),
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $structure = $this->structure->forArea($area);
        // Kept in the clipboard: another area may take it.
        if ($envelope->scope === ClipboardEnvelope::SCOPE_SECTION && !$structure->canEditSections()) {
            return new JsonResponse(['error' => 'sections_locked'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if ($envelope->scope === ClipboardEnvelope::SCOPE_SECTION
            && RestoredStructure::tooLarge([$envelope->payload])) {
            return new JsonResponse(['error' => 'too_large'], Response::HTTP_REQUEST_ENTITY_TOO_LARGE);
        }

        // Resolved against the target area, so a forged body cannot use an
        // area it may edit to place content inside one it may not.
        $targetBlock = $this->resolveBlock($body['targetBlockId'] ?? null, $area);
        $targetSection = $targetBlock?->getColumn()?->getSection()
            ?? $this->resolveSection($body['targetSectionId'] ?? null, $area);

        $before = $this->events?->dispatch(new BeforeContentInsertEvent($area, ContentInsertOrigin::PASTE));
        if ($before?->isRefused()) {
            return EventRefusal::response($before);
        }
        $inserted = InsertedContent::before($area);

        try {
            $result = $this->journal->record(
                $area,
                'clipboard.paste',
                JournalScope::structure(),
                fn (): PasteResult => $this->pasteInto($envelope, $area, $targetSection, $targetBlock, $structure),
            );
        } catch (NoPasteTargetException) {
            return new JsonResponse(['error' => 'no_target'], Response::HTTP_UNPROCESSABLE_ENTITY);
        } catch (IncompatibleTemplateException $e) {
            return new JsonResponse([
                'error' => 'incompatible_clipboard',
                'missingTypes' => $e->getMissingTypes(),
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        } catch (UnsupportedTemplateFormatException | UnreadableClipboardException) {
            return $this->unreadable('payload');
        }

        // After the flush: what is kept beside a block needs its id.
        $restored = $result->entity instanceof Section
            ? $this->snapshots->restoreSection($result->entity, $envelope->payload)
            : $this->snapshots->restoreBlock($result->entity, $envelope->payload);
        if ($restored) {
            $this->em->flush();
        }
        $this->events?->dispatch($inserted->after($area, ContentInsertOrigin::PASTE));

        $section = $result->entity instanceof Section
            ? $result->entity
            : $result->entity->getColumn()?->getSection();

        return new JsonResponse([
            'scope' => $envelope->scope,
            'sectionId' => $section?->getId(),
            'blockId' => $result->entity instanceof Block ? $result->entity->getId() : null,
            'skippedBlockCount' => $result->skippedBlockCount,
            'skippedBlockTypes' => $result->skippedBlockTypes,
            'droppedFields' => $result->droppedFields,
        ] + $this->hotReload($result->entity, $targetSection, $targetBlock));
    }

    /**
     * The pasted markup and the node it goes after, or `hotReload: false`.
     * No anchor at all means the end of the area.
     *
     * @see docs/internals/frontend.md#hot-reload-and-when-it-is-refused
     *
     * @return array<string, mixed>
     */
    private function hotReload(Section|Block $pasted, ?Section $targetSection, ?Block $targetBlock): array
    {
        if ($this->renderer === null || $this->blockTypes === null) {
            return ['hotReload' => false];
        }
        $policy = new PreviewHotReload($this->blockTypes);
        $context = RenderContext::forPreview();

        if ($pasted instanceof Section) {
            // A tab joins a group whose nav the server draws.
            $isTab = SectionTabs::fromSettings($pasted->getEffectiveSettings(preferDraft: true)) !== null;
            if ($isTab || !$policy->section($pasted)) {
                return ['hotReload' => false];
            }
            $blocks = [];
            foreach ($pasted->getColumns() as $column) {
                array_push($blocks, ...$column->getBlocks()->toArray());
            }

            return [
                'hotReload' => true,
                'html' => $this->renderer->renderSection($pasted, $context),
                'afterSectionId' => $targetSection?->getId(),
            ] + ($this->dependents?->payload($blocks, $context) ?? []);
        }

        $column = $pasted->getColumn();
        $anchor = match (true) {
            $targetBlock !== null => ['afterBlockId' => $targetBlock->getId()],
            // Hidden sections: the column may be new, not in the preview.
            $targetSection !== null && $column?->getSection() === $targetSection => ['columnId' => $column->getId()],
            default => null,
        };
        if ($anchor === null || !$policy->block($pasted)) {
            return ['hotReload' => false];
        }

        return [
            'hotReload' => true,
            'html' => $this->renderer->renderBlock($pasted, $context),
        ] + $anchor + ($this->dependents?->payload([$pasted], $context) ?? []);
    }

    /**
     * The write itself, wrapped by the journal so an undo knows which ids the
     * paste produced.
     *
     * @throws NoPasteTargetException
     * @throws UnreadableClipboardException
     * @throws IncompatibleTemplateException
     * @throws UnsupportedTemplateFormatException
     */
    private function pasteInto(
        ClipboardEnvelope $envelope,
        ContentArea $area,
        ?Section $section,
        ?Block $block,
        BuilderStructure $structure,
    ): PasteResult {
        $result = $envelope->scope === ClipboardEnvelope::SCOPE_SECTION
            ? $this->paster->pasteSection($envelope->payload, $area, $section)
            : $this->pasteBlock($envelope->payload, $section, $block, $area, $structure);

        $this->em->persist($result->entity);
        $this->em->flush();

        return $result;
    }

    /**
     * A block needs a column to land in, which the selection has to supply:
     * the selected block's column, or the first column of its section.
     *
     * @param array<string, mixed> $payload
     *
     * @throws NoPasteTargetException        when the selection has no column
     * @throws UnreadableClipboardException  when the payload is not a snapshot
     * @throws IncompatibleTemplateException when the block's type is gone
     */
    private function pasteBlock(
        array $payload,
        ?Section $section,
        ?Block $after,
        ContentArea $area,
        BuilderStructure $structure,
    ): PasteResult {
        $column = $after?->getColumn() ?? $this->firstColumn($section);
        // Without sections in the UI the end of the area is the only place
        // left, so it is no guess.
        if (!$column && !$structure->showsSections()) {
            $column = AppendTarget::column($this->content, $area, $structure);
        }
        if (!$column) {
            throw new NoPasteTargetException();
        }

        return $this->paster->pasteBlock($payload, $column, $after);
    }

    private function firstColumn(?Section $section): ?Column
    {
        if (!$section) {
            return null;
        }

        return DraftOrder::columns($section)[0] ?? null;
    }

    private function resolveSection(mixed $id, ContentArea $area): ?Section
    {
        if (!is_int($id) && !(is_string($id) && ctype_digit($id))) {
            return null;
        }

        $section = $this->em->find(Section::class, (int) $id);

        return $section && $section->getContentArea() === $area && !$section->isDeleted() ? $section : null;
    }

    private function resolveBlock(mixed $id, ContentArea $area): ?Block
    {
        if (!is_int($id) && !(is_string($id) && ctype_digit($id))) {
            return null;
        }

        $block = $this->em->find(Block::class, (int) $id);
        $blockArea = $block?->getColumn()?->getSection()?->getContentArea();

        return $block && $blockArea === $area && !$block->isDeleted() ? $block : null;
    }

    /**
     * @param ClipboardEnvelope::SCOPE_* $scope
     * @param array<string, mixed>       $payload
     *
     * @return array<string, mixed>
     */
    private function envelope(string $scope, array $payload): array
    {
        return (new ClipboardEnvelope($scope, $payload, $this->contentVersion))->toArray();
    }

    /**
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $extensions
     *
     * @return array<string, mixed>
     */
    private function withExtensions(array $payload, array $extensions): array
    {
        if ($extensions !== []) {
            $payload[SnapshotExtensions::PAYLOAD_KEY] = $extensions;
        }

        return $payload;
    }

    private function unreadable(string $part): JsonResponse
    {
        return new JsonResponse(
            ['error' => 'unreadable_clipboard', 'part' => $part],
            Response::HTTP_UNPROCESSABLE_ENTITY,
        );
    }
}
