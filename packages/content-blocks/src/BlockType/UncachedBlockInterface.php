<?php

declare(strict_types=1);

namespace ContentBlocks\BlockType;

/**
 * Marks a block type whose view changes without a Publish (a price, a stock, a
 * greeting): the render cache keeps its place and renders it on every request.
 *
 * @see docs/guide/caching.md#a-block-that-must-not-be-cached
 */
interface UncachedBlockInterface
{
}
