<?php

declare(strict_types=1);

namespace App\ContentBlocks\Block;

use ContentBlocks\Entity\Block;
use ContentBlocks\Rendering\AreaBlocksInterface;
use ContentBlocks\Rendering\BlockDataResolverInterface;
use ContentBlocks\Rendering\RenderContext;
use ContentBlocks\Rendering\RenderMode;

/**
 * Gives a counter total the sum it shows, read from the counters the page
 * renders in the same mode: the draft in the builder, the published page else.
 */
final class CounterTotalResolver implements BlockDataResolverInterface
{
    public function __construct(private readonly AreaBlocksInterface $areaBlocks)
    {
    }

    public function resolve(Block $block, RenderContext $context, array $data): array
    {
        $area = $block->getColumn()?->getSection()?->getContentArea();
        if ($block->getType() !== CounterTotalBlock::TYPE || $area === null) {
            return $data;
        }

        $mode = $context->mode ?? RenderMode::PUBLIC;
        $total = 0;
        foreach ($this->areaBlocks->blocks($area, $mode) as $other) {
            if ($other->getType() === 'counter') {
                $total += (int) ($this->areaBlocks->data($other, $mode)['value'] ?? 0);
            }
        }

        return ['total' => $total] + $data;
    }
}
