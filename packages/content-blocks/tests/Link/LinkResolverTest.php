<?php

declare(strict_types=1);

namespace ContentBlocks\Tests\Link;

use ContentBlocks\Link\LinkContext;
use ContentBlocks\Link\LinkProviderRegistry;
use ContentBlocks\Link\LinkReference;
use ContentBlocks\Link\LinkResolver;
use ContentBlocks\Rendering\RenderMode;
use PHPUnit\Framework\TestCase;

final class LinkResolverTest extends TestCase
{
    public function testEachProviderIsAskedOnceForAllItsIds(): void
    {
        $pages = new FakeLinkProvider('page');
        $products = new FakeLinkProvider('product', ['7' => 'chair']);
        $resolver = new LinkResolver(new LinkProviderRegistry([$pages, $products]));

        $result = $resolver->resolve([
            LinkReference::create('page', 1),
            LinkReference::create('product', 7),
            LinkReference::create('page', 42, 'team'),
            LinkReference::create('page', 1),
        ], new LinkContext());

        $this->assertSame([['1', '42']], $pages->resolveCalls);
        $this->assertSame([['7']], $products->resolveCalls);
        $this->assertSame('/about', $result['page:42']?->url);
        $this->assertSame('/chair', $result['product:7']?->url);
    }

    public function testAnAnswerIsKeptForTheRequest(): void
    {
        $pages = new FakeLinkProvider();
        $resolver = new LinkResolver(new LinkProviderRegistry([$pages]));
        $context = new LinkContext();

        $resolver->resolveOne(LinkReference::create('page', 1), $context);
        $resolver->resolveOne(LinkReference::create('page', 1), $context);
        $resolver->resolveOne(LinkReference::create('page', 99), $context);
        $resolver->resolveOne(LinkReference::create('page', 99), $context);

        $this->assertSame([['1'], ['99']], $pages->resolveCalls);

        $resolver->reset();
        $resolver->resolveOne(LinkReference::create('page', 1), $context);
        $this->assertCount(3, $pages->resolveCalls);
    }

    public function testEachLocaleAndModeIsAskedOnItsOwn(): void
    {
        $pages = new FakeLinkProvider();
        $resolver = new LinkResolver(new LinkProviderRegistry([$pages]));
        $reference = LinkReference::create('page', 42);

        $fr = $resolver->resolveOne($reference, new LinkContext(RenderMode::PUBLIC, 'fr'));
        $en = $resolver->resolveOne($reference, new LinkContext(RenderMode::PUBLIC, 'en'));
        $resolver->resolveOne($reference, new LinkContext(RenderMode::PREVIEW, 'en'));

        $this->assertSame('/fr/about', $fr?->url);
        $this->assertSame('/en/about', $en?->url);
        $this->assertCount(3, $pages->resolveCalls);
    }

    public function testAMissingIdOrAnUnknownProviderDoesNotResolve(): void
    {
        $resolver = new LinkResolver(new LinkProviderRegistry([new FakeLinkProvider()]));

        $this->assertNull($resolver->resolveOne(LinkReference::create('page', 99), new LinkContext()));
        $this->assertNull($resolver->resolveOne(LinkReference::create('product', 1), new LinkContext()));
    }

    public function testAProviderThatThrowsCostsItsLinksOnly(): void
    {
        $broken = new FakeLinkProvider('page');
        $broken->throws = true;
        $resolver = new LinkResolver(new LinkProviderRegistry([$broken, new FakeLinkProvider('product', ['7' => 'chair'])]));

        $result = $resolver->resolve([
            LinkReference::create('page', 1),
            LinkReference::create('product', 7),
        ], new LinkContext());

        $this->assertNull($result['page:1']);
        $this->assertSame('/chair', $result['product:7']?->url);
    }

    public function testWarmingRunsOncePerKeyAndScope(): void
    {
        $pages = new FakeLinkProvider();
        $resolver = new LinkResolver(new LinkProviderRegistry([$pages]));
        $collected = 0;
        $collect = static function () use (&$collected): array {
            ++$collected;

            return [LinkReference::create('page', 1), LinkReference::create('page', 42)];
        };

        $resolver->warm('area:1', $collect, new LinkContext());
        $resolver->warm('area:1', $collect, new LinkContext());
        $resolver->resolveOne(LinkReference::create('page', 42), new LinkContext());

        $this->assertSame(1, $collected);
        $this->assertSame([['1', '42']], $pages->resolveCalls);
    }
}
