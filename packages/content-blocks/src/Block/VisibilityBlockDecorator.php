<?php

declare(strict_types=1);

namespace ContentBlocks\Block;

use ContentBlocks\Entity\Block;
use ContentBlocks\Rendering\ViewportVisibility;

/**
 * Hides a block on the viewports its sidebar names.
 *
 * @internal
 *
 * @see docs/internals/rendering.md#visibility-per-viewport
 */
final class VisibilityBlockDecorator implements BlockDecoratorInterface
{
    public function decorate(array $data, Block $block): BlockDecoration
    {
        return new BlockDecoration(ViewportVisibility::classes(ViewportVisibility::ofBlock($data)));
    }
}
