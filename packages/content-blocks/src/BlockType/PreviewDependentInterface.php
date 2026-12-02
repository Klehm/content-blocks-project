<?php

declare(strict_types=1);

namespace ContentBlocks\BlockType;

use ContentBlocks\Entity\Block;

/**
 * Optional companion to {@see BlockTypeInterface}, for a block that shows what
 * other blocks hold: the builder re-renders it when one of those changes.
 *
 * @see docs/guide/custom-blocks.md#blocks-that-read-other-blocks
 */
interface PreviewDependentInterface
{
    /**
     * Called in the builder only, after $changed was edited, added, deleted
     * (`isDeleted()` then true), moved or duplicated.
     *
     * @param Block $block   a live block of this type, in the same area
     * @param Block $changed never $block itself
     */
    public function dependsOn(Block $block, Block $changed): bool;
}
