<?php

declare(strict_types=1);

namespace ContentBlocks\Tests\Rendering;

use ContentBlocks\Entity\Block;
use ContentBlocks\Rendering\AreaBlocks;
use ContentBlocks\Rendering\RenderMode;
use ContentBlocks\Tests\Controller\ControllerTestCase;

final class AreaBlocksTest extends ControllerTestCase
{
    public function testThePreviewListsTheLiveDraftInPageOrder(): void
    {
        $area = $this->makeArea(1);
        $second = $this->makeSection($area, 20, previewPosition: 1);
        $first = $this->makeSection($area, 10, previewPosition: 0);
        $right = $this->makeColumn($first, 12, previewPosition: 1);
        $left = $this->makeColumn($first, 11, previewPosition: 0);
        $this->makeBlock($right, 103);
        $this->makeBlock($left, 102, previewPosition: 1);
        $this->makeBlock($left, 101, previewPosition: 0);
        $this->makeBlock($left, 104, previewPosition: 2)->setDeleted(true);
        $this->makeBlock($this->makeColumn($second, 21), 201);
        $gone = $this->makeSection($area, 30, previewPosition: 2);
        $this->makeBlock($this->makeColumn($gone, 31), 301);
        $gone->setDeleted(true);

        $ids = array_map(
            static fn (Block $b) => $b->getId(),
            (new AreaBlocks())->blocks($area, RenderMode::PREVIEW),
        );

        $this->assertSame([101, 102, 103, 201], $ids);
    }

    public function testThePublicListKeepsADraftDeleteAndSkipsTheUnpublished(): void
    {
        $area = $this->makeArea(1);
        $section = $this->makeSection($area, 10);
        $column = $this->makeColumn($section, 11);
        $live = $this->makeBlock($column, 101);
        $live->setDraftData(['n' => 1]);
        $deleted = $this->makeBlock($column, 102, previewPosition: 1);
        $deleted->setDraftData(['n' => 2]);
        $section->publish();
        $column->publish();
        $live->publish();
        $deleted->publish();
        $deleted->setDeleted(true);
        $this->makeBlock($column, 103, previewPosition: 2)->setDraftData(['n' => 3]);
        $live->setDraftData(['n' => 10]);

        $reader = new AreaBlocks();
        $blocks = $reader->blocks($area, RenderMode::PUBLIC);

        $this->assertSame([101, 102], array_map(static fn (Block $b) => $b->getId(), $blocks));
        $this->assertSame(['n' => 1], $reader->data($live, RenderMode::PUBLIC));
        $this->assertSame(['n' => 10], $reader->data($live, RenderMode::PREVIEW));
    }
}
