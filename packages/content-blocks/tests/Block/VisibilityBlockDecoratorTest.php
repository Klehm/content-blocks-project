<?php

declare(strict_types=1);

namespace ContentBlocks\Tests\Block;

use ContentBlocks\Block\VisibilityBlockDecorator;
use ContentBlocks\Entity\Block;
use PHPUnit\Framework\TestCase;

final class VisibilityBlockDecoratorTest extends TestCase
{
    public function testOnlyKnownViewportsHideABlock(): void
    {
        $classes = static fn (array $data): array => (new VisibilityBlockDecorator())
            ->decorate($data, new Block())->classes;

        $this->assertSame([], $classes([]));
        $this->assertSame([], $classes(['_hiddenOn' => 'mobile']));
        $this->assertSame(['cb-hide-t', 'cb-hide-m'], $classes(['_hiddenOn' => ['mobile', 'x"', 'tablet']]));
        $this->assertSame([], $classes(['hiddenOn' => ['mobile']]), 'a block type may own that name');
    }
}
