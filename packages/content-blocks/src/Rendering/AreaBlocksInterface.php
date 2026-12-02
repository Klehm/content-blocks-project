<?php

declare(strict_types=1);

namespace ContentBlocks\Rendering;

use ContentBlocks\Entity\Block;
use ContentBlocks\Entity\ContentArea;

/**
 * The blocks a page shows in one mode, and the data each one renders from:
 * for a block whose view reads its neighbours.
 *
 * @see docs/guide/custom-blocks.md#blocks-that-read-other-blocks
 */
interface AreaBlocksInterface
{
    /**
     * In page order: section, column, then block. A block deleted in the
     * draft is left out of PREVIEW, and still in PUBLIC until Publish.
     *
     * @return list<Block>
     */
    public function blocks(ContentArea $area, RenderMode $mode): array;

    /**
     * The stored data the mode renders, before any resolver.
     *
     * @return array<string, mixed>
     */
    public function data(Block $block, RenderMode $mode): array;
}
