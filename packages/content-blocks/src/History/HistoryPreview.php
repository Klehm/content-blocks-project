<?php

declare(strict_types=1);

namespace ContentBlocks\History;

use ContentBlocks\BlockType\BlockTypeRegistry;
use ContentBlocks\Entity\Block;
use ContentBlocks\Entity\Column;
use ContentBlocks\Entity\Section;
use ContentBlocks\Rendering\BlockRendererInterface;
use ContentBlocks\Rendering\PreviewDependents;
use ContentBlocks\Rendering\RenderContext;
use Doctrine\ORM\EntityManagerInterface;

/**
 * The preview markup of what an undo or a redo changed, so the builder swaps
 * it in place; null when only a reload shows it right.
 *
 * @see docs/internals/history.md#a-value-step-is-swapped-not-reloaded
 *
 * @internal
 */
final class HistoryPreview
{
    /** Op fields a swap renders; anything else moves the page around. */
    private const VALUE_FIELDS = [
        AreaStateSnapshot::T_BLOCK => 'data',
        AreaStateSnapshot::T_SECTION => 'settings',
        AreaStateSnapshot::T_COLUMN => 'settings',
    ];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly BlockRendererInterface $renderer,
        private readonly BlockTypeRegistry $blockTypes,
        private readonly ?PreviewDependents $dependents = null,
    ) {
    }

    /**
     * @param list<array<string, mixed>> $appliedOps
     *
     * @return array{
     *     blocks: list<array{id: int, html: string}>,
     *     sections: list<array{id: int, html: string}>,
     *     dependents?: list<array{id: int, html: string}>,
     *     dependentsReload?: true,
     * }|null
     */
    public function of(array $appliedOps): ?array
    {
        if ($appliedOps === []) {
            return null;
        }

        $blocks = [];
        $sections = [];
        foreach ($appliedOps as $op) {
            $type = $op['t'] ?? null;
            $set = $op['set'] ?? null;
            $id = $op['id'] ?? null;
            if (!\is_string($type) || !\is_int($id) || !\is_array($set)) {
                return null;
            }
            $field = self::VALUE_FIELDS[$type] ?? null;
            if ($field === null || array_keys($set) !== [$field]) {
                return null;
            }

            $node = match ($type) {
                AreaStateSnapshot::T_BLOCK => $this->liveBlock($id),
                AreaStateSnapshot::T_COLUMN => $this->liveColumnSection($id),
                default => $this->em->find(Section::class, $id),
            };
            if ($node instanceof Block) {
                $blocks[$id] = $node;
            } elseif ($node instanceof Section && !$node->isDeleted() && $node->getId() !== null) {
                $sections[$node->getId()] = $node;
            } else {
                return null;
            }
        }

        try {
            return $this->render($blocks, $sections);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param array<int, Block>   $blocks
     * @param array<int, Section> $sections
     *
     * @return array{
     *     blocks: list<array{id: int, html: string}>,
     *     sections: list<array{id: int, html: string}>,
     *     dependents?: list<array{id: int, html: string}>,
     *     dependentsReload?: true,
     * }
     */
    private function render(array $blocks, array $sections): array
    {
        $context = RenderContext::forPreview();
        $payload = ['blocks' => [], 'sections' => []];
        foreach ($blocks as $id => $block) {
            $payload['blocks'][] = ['id' => $id, 'html' => $this->renderer->renderBlock($block, $context)];
        }
        foreach ($sections as $id => $section) {
            $payload['sections'][] = ['id' => $id, 'html' => $this->renderer->renderSection($section, $context)];
        }

        return $payload + ($blocks === [] ? [] : ($this->dependents?->payload($blocks, $context) ?? []));
    }

    private function liveColumnSection(int $id): ?Section
    {
        $column = $this->em->find(Column::class, $id);

        return $column === null || $column->isDeleted() ? null : $column->getSection();
    }

    /** A block the preview shows and can swap without its JS running again. */
    private function liveBlock(int $id): ?Block
    {
        $block = $this->em->find(Block::class, $id);
        $column = $block?->getColumn();
        $section = $column?->getSection();
        if ($block === null || $block->isDeleted() || $column === null || $column->isDeleted()
            || $section === null || $section->isDeleted()) {
            return null;
        }

        $type = $this->blockTypes->has($block->getType()) ? $this->blockTypes->get($block->getType()) : null;

        return $type !== null && $type->supportsPreviewHotReload() ? $block : null;
    }
}
