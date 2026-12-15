<?php

declare(strict_types=1);

namespace ContentBlocks\Rendering;

use ContentBlocks\BlockType\BlockTypeRegistry;
use ContentBlocks\Entity\Block;
use ContentBlocks\Entity\Section;

/**
 * Whether new markup may be dropped into the preview without its JS running.
 *
 * @see docs/internals/frontend.md#hot-reload-and-when-it-is-refused
 *
 * @internal
 */
final class PreviewHotReload
{
    public function __construct(private readonly BlockTypeRegistry $blockTypes)
    {
    }

    public function block(Block $block): bool
    {
        $type = $block->getType();

        return $this->blockTypes->has($type) && $this->blockTypes->get($type)->supportsPreviewHotReload();
    }

    /** Every live block opts in; an empty section trivially does. */
    public function section(Section $section): bool
    {
        foreach ($section->getColumns() as $column) {
            foreach ($column->getBlocks() as $block) {
                if (!$block->isDeleted() && !$this->block($block)) {
                    return false;
                }
            }
        }

        return true;
    }
}
