<?php

declare(strict_types=1);

namespace ContentBlocks\Rendering;

use ContentBlocks\BlockType\BlockTypeRegistry;
use ContentBlocks\BlockType\PreviewDependentInterface;
use ContentBlocks\Doctrine\ContentAreaTreeLoader;
use ContentBlocks\Entity\Block;

/**
 * The blocks to re-render beside the ones a builder action changed, shipped in
 * its response so the preview swaps them too.
 *
 * @see docs/internals/frontend.md#blocks-that-read-other-blocks
 *
 * @internal
 */
final class PreviewDependents
{
    public function __construct(
        private readonly BlockTypeRegistry $blockTypes,
        private readonly BlockRendererInterface $renderer,
        private readonly AreaBlocksInterface $areaBlocks = new AreaBlocks(),
        private readonly ?ContentAreaTreeLoader $treeLoader = null,
    ) {
    }

    /**
     * `dependentsReload` when one cannot be swapped: the builder reloads.
     *
     * @param iterable<Block> $changed
     *
     * @return array{
     *     dependents?: list<array{id: int, html: string}>,
     *     dependentsReload?: true,
     * }
     */
    public function payload(iterable $changed, ?RenderContext $context = null): array
    {
        if (!$this->anyDependentType()) {
            return [];
        }

        $changedIds = [];
        $area = null;
        foreach ($changed as $block) {
            $id = $block->getId();
            if ($id !== null) {
                $changedIds[$id] = $block;
                $area ??= $block->getColumn()?->getSection()?->getContentArea();
            }
        }
        if ($area === null) {
            return [];
        }

        $this->treeLoader?->load($area);
        $context = ($context ?? RenderContext::forPreview())->withMode(RenderMode::PREVIEW);
        $dependents = [];
        foreach ($this->areaBlocks->blocks($area, RenderMode::PREVIEW) as $block) {
            $id = $block->getId();
            if ($id === null || isset($changedIds[$id]) || !$this->dependsOnAny($block, $changedIds)) {
                continue;
            }
            $html = $this->render($block, $context);
            if ($html === null) {
                return ['dependentsReload' => true];
            }
            $dependents[] = ['id' => $id, 'html' => $html];
        }

        return $dependents === [] ? [] : ['dependents' => $dependents];
    }

    private function anyDependentType(): bool
    {
        foreach ($this->blockTypes->all() as $type) {
            if ($type instanceof PreviewDependentInterface) {
                return true;
            }
        }

        return false;
    }

    /** @param array<int, Block> $changed */
    private function dependsOnAny(Block $block, array $changed): bool
    {
        $type = $this->blockTypes->has($block->getType()) ? $this->blockTypes->get($block->getType()) : null;
        if (!$type instanceof PreviewDependentInterface) {
            return false;
        }
        foreach ($changed as $other) {
            if ($type->dependsOn($block, $other)) {
                return true;
            }
        }

        return false;
    }

    /** Null when the block opts out of hot reload or fails to render. */
    private function render(Block $block, RenderContext $context): ?string
    {
        if (!$this->blockTypes->get($block->getType())->supportsPreviewHotReload()) {
            return null;
        }

        try {
            return $this->renderer->renderBlock($block, $context);
        } catch (\Throwable) {
            return null;
        }
    }
}
