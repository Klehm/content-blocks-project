<?php

declare(strict_types=1);

namespace ContentBlocks\Tests\Link;

use ContentBlocks\Link\LinkCacheTags;
use ContentBlocks\Rendering\Cache\RenderCacheTags;
use PHPUnit\Framework\TestCase;

final class LinkCacheTagsTest extends TestCase
{
    public function testAPlainIdIsKeptReadable(): void
    {
        $this->assertSame('cb_link.page.42', LinkCacheTags::for('page', 42));
    }

    public function testAnIdWithReservedCharactersIsHashedIntoAValidTag(): void
    {
        $tag = LinkCacheTags::for('product', 'SKU:1/2');

        $this->assertStringStartsWith('cb_link.product.~', $tag);
        $this->assertNotSame($tag, LinkCacheTags::for('product', 'SKU:1/3'));
        // Would throw on a reserved character.
        (new RenderCacheTags())->add($tag);
    }

    public function testProviderAndIdCannotCollide(): void
    {
        $this->assertNotSame(LinkCacheTags::for('a_b', 'c'), LinkCacheTags::for('a', 'b_c'));
    }
}
