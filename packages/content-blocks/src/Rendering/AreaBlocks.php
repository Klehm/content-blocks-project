<?php

declare(strict_types=1);

namespace ContentBlocks\Rendering;

use ContentBlocks\Entity\Block;
use ContentBlocks\Entity\ContentArea;

/**
 * {@see AreaBlocksInterface} on the renderer's own tree, so a block reading
 * its neighbours sees exactly what the page shows.
 */
final class AreaBlocks implements AreaBlocksInterface
{
    private readonly RenderTree $tree;

    private readonly CoreBlockDataResolver $data;

    public function __construct()
    {
        $this->tree = new RenderTree();
        $this->data = new CoreBlockDataResolver();
    }

    public function blocks(ContentArea $area, RenderMode $mode): array
    {
        $preview = $mode === RenderMode::PREVIEW;
        $buckets = $preview ? [] : $this->tree->publishedColumnBuckets($area);
        $blocks = [];

        foreach ($this->tree->sections($area, $mode) as $section) {
            if ($preview && $section->isDeleted()) {
                continue;
            }
            foreach ($this->tree->columns($section, $mode) as $column) {
                if ($preview && $column->isDeleted()) {
                    continue;
                }
                foreach ($this->tree->blocks($column, $mode, $buckets) as $block) {
                    if (!$preview || !$block->isDeleted()) {
                        $blocks[] = $block;
                    }
                }
            }
        }

        return $blocks;
    }

    public function data(Block $block, RenderMode $mode): array
    {
        return $this->data->resolve($block, new RenderContext($mode), []);
    }
}
