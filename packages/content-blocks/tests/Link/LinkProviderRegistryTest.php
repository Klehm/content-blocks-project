<?php

declare(strict_types=1);

namespace ContentBlocks\Tests\Link;

use ContentBlocks\Link\LinkProviderRegistry;
use PHPUnit\Framework\TestCase;

final class LinkProviderRegistryTest extends TestCase
{
    public function testProvidersAreKeyed(): void
    {
        $page = new FakeLinkProvider('page');
        $registry = new LinkProviderRegistry([$page, new FakeLinkProvider('product')]);

        $this->assertSame($page, $registry->get('page'));
        $this->assertNull($registry->get('nope'));
        $this->assertSame(['page', 'product'], array_keys($registry->all()));
        $this->assertFalse($registry->isEmpty());
        $this->assertTrue((new LinkProviderRegistry())->isEmpty());
    }

    public function testTwoProvidersWithOneKeyAreRefused(): void
    {
        $this->expectException(\LogicException::class);
        (new LinkProviderRegistry([new FakeLinkProvider('page'), new FakeLinkProvider('page')]))->all();
    }

    public function testAKeyThatCannotBeInATokenIsRefused(): void
    {
        $this->expectException(\LogicException::class);
        (new LinkProviderRegistry([new FakeLinkProvider('my-pages')]))->all();
    }
}
