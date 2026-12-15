<?php

declare(strict_types=1);

namespace ContentBlocks\Tests\Rendering\Cache;

use ContentBlocks\Entity\ContentArea;
use ContentBlocks\Rendering\Cache\CachingBlockRenderer;
use ContentBlocks\Rendering\Cache\RenderCacheTags;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;

final class RenderCacheTagsTest extends TestCase
{
    // A preview, a headless render, the cache off: nothing is being stored.
    public function testOutsideACachedRenderAddingIsANoOp(): void
    {
        $tags = new RenderCacheTags();
        $tags->add('catalog');

        $this->assertSame(['x', []], $tags->collect(static fn (): string => 'x'));
    }

    public function testARenderCollectsItsTagsOnce(): void
    {
        $tags = new RenderCacheTags();

        [$html, $collected] = $tags->collect(static function () use ($tags): string {
            $tags->add('catalog', 'product_12');
            $tags->add('catalog');

            return '<p>';
        });

        $this->assertSame('<p>', $html);
        $this->assertSame(['catalog', 'product_12'], $collected);
    }

    // An area rendered inside another: the outer page depends on it too.
    public function testANestedRenderTagsTheOneHoldingIt(): void
    {
        $tags = new RenderCacheTags();

        [$inner, $outer] = $tags->collect(static function () use ($tags): array {
            $tags->add('outer');

            return $tags->collect(static fn () => $tags->add('inner'))[1];
        });

        $this->assertSame(['inner'], $inner);
        $this->assertSame(['outer', 'inner'], $outer);
    }

    public function testAThrowingRenderLeavesNoFrameBehind(): void
    {
        $tags = new RenderCacheTags();
        try {
            $tags->collect(static fn () => throw new \RuntimeException());
        } catch (\RuntimeException) {
        }

        $this->assertSame([null, []], $tags->collect(static function () {
            return null;
        }));
        $tags->add('late');
        $this->assertSame([null, []], $tags->collect(static fn () => null));
    }

    // Worker mode: a request that died mid-render hands nothing on.
    public function testResetDropsOpenFrames(): void
    {
        $tags = new RenderCacheTags();
        $leak = new \ReflectionProperty($tags, 'frames');
        $leak->setValue($tags, [['stale' => true]]);

        $tags->reset();

        $this->assertSame([], $leak->getValue($tags));
    }

    /** @return iterable<string, array{string}> */
    public static function badTags(): iterable
    {
        yield 'empty' => [''];
        yield 'colon' => ['sellsy:catalog'];
        yield 'slash' => ['page/12'];
        yield 'brace' => ['{x}'];
    }

    #[DataProvider('badTags')]
    public function testAReservedCharacterIsRefusedAtOnce(string $tag): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new RenderCacheTags())->add($tag);
    }

    public function testInvalidateNeedsATagAwarePool(): void
    {
        $this->assertFalse((new RenderCacheTags())->invalidate('catalog'));
        $this->assertFalse((new RenderCacheTags(new ArrayAdapter()))->invalidate('catalog'));

        $pool = new TagAwareAdapter(new ArrayAdapter());
        $pool->get('page', static function ($item): string {
            $item->tag('catalog');

            return 'html';
        });
        $this->assertTrue((new RenderCacheTags($pool))->invalidate('catalog'));
        $this->assertFalse($pool->hasItem('page'));
    }

    public function testTheAreaTagIsTheOnePublishInvalidates(): void
    {
        $this->assertSame('cb_area_7', RenderCacheTags::area(7));
        $this->assertSame(CachingBlockRenderer::tag(7), RenderCacheTags::area(7));
        $this->assertSame('cb_area_0', RenderCacheTags::area(new ContentArea()));
    }
}
