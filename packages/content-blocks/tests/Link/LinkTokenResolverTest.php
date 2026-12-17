<?php

declare(strict_types=1);

namespace ContentBlocks\Tests\Link;

use ContentBlocks\Entity\Block;
use ContentBlocks\Entity\Column;
use ContentBlocks\Entity\ContentArea;
use ContentBlocks\Entity\Section;
use ContentBlocks\Link\LinkProviderRegistry;
use ContentBlocks\Link\LinkResolver;
use ContentBlocks\Link\LinkTokenResolver;
use ContentBlocks\Rendering\Cache\RenderCacheTags;
use ContentBlocks\Rendering\RenderContext;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

final class LinkTokenResolverTest extends TestCase
{
    private FakeLinkProvider $pages;

    protected function setUp(): void
    {
        $this->pages = new FakeLinkProvider('page', ['1' => 'home', '42' => 'about'], ['sandbox_pages']);
    }

    private function resolver(?RenderCacheTags $tags = null, ?RequestStack $requests = null): LinkTokenResolver
    {
        return new LinkTokenResolver(
            new LinkResolver(new LinkProviderRegistry([$this->pages])),
            $tags,
            $requests,
        );
    }

    public function testTokensBecomeUrlsAtAnyDepth(): void
    {
        $data = [
            'text' => 'Go',
            'url' => 'cb-link:page:42#team',
            'items' => [['url' => 'cb-link:page:1'], ['url' => '/typed']],
        ];

        $resolved = $this->resolver()->resolve(new Block(), RenderContext::forPublic(), $data);

        $this->assertSame('/about#team', $resolved['url']);
        $this->assertSame('/home', $resolved['items'][0]['url']);
        $this->assertSame('/typed', $resolved['items'][1]['url']);
        $this->assertSame('Go', $resolved['text']);
    }

    public function testAReferenceThatDoesNotResolveRendersNoLink(): void
    {
        $resolved = $this->resolver()->resolve(new Block(), RenderContext::forPublic(), [
            'url' => 'cb-link:page:99',
            'other' => 'cb-link:nope:1',
            'malformed' => 'cb-link:Page:1',
        ]);

        $this->assertSame(['url' => '', 'other' => '', 'malformed' => ''], $resolved);
    }

    public function testALinkInRichTextIsResolvedOrUnwrapped(): void
    {
        $resolved = $this->resolver()->resolve(new Block(), RenderContext::forPublic(), [
            'content' => '<p><a href="cb-link:page:42">About</a> and '
                . '<a href="cb-link:page:99">gone</a></p>',
        ]);

        $this->assertSame('<p><a href="/about">About</a> and gone</p>', $resolved['content']);
        $this->assertCount(1, $this->pages->resolveCalls);
    }

    public function testDataWithoutReferencesIsLeftAloneAndAsksNothing(): void
    {
        $data = ['url' => 'https://example.com', 'n' => 3];

        $this->assertSame($data, $this->resolver()->resolve(new Block(), RenderContext::forPublic(), $data));
        $this->assertSame([], $this->pages->resolveCalls);
    }

    public function testTheLocaleIsTheContextsElseTheRequests(): void
    {
        $requests = new RequestStack();
        $request = new Request();
        $request->setLocale('de');
        $requests->push($request);
        $resolver = $this->resolver(null, $requests);

        $this->assertSame('/de/about', $resolver->resolve(new Block(), RenderContext::forPublic(), ['url' => 'cb-link:page:42'])['url']);
        $this->assertSame('/en/about', $resolver->resolve(new Block(), RenderContext::forPublic('en'), ['url' => 'cb-link:page:42'])['url']);
    }

    public function testTheRenderIsTaggedWithEachTargetResolvedOrNot(): void
    {
        $tags = new RenderCacheTags();
        $resolver = $this->resolver($tags);

        [, $collected] = $tags->collect(static fn () => $resolver->resolve(
            new Block(),
            RenderContext::forPublic(),
            ['a' => 'cb-link:page:42', 'b' => 'cb-link:page:99'],
        ));

        sort($collected);
        $this->assertSame(['cb_link.page.42', 'cb_link.page.99', 'sandbox_pages'], $collected);
    }

    public function testAPageCostsOneBatchWhatEverItsBlocks(): void
    {
        $area = $this->area([
            ['url' => 'cb-link:page:1'],
            ['url' => 'cb-link:page:42'],
            ['text' => 'no link'],
        ]);
        $resolver = $this->resolver();

        foreach ($this->blocks($area) as $block) {
            $resolver->resolve($block, RenderContext::forPublic(), $block->getPublishedData() ?? []);
        }

        $this->assertSame([['1', '42']], $this->pages->resolveCalls);
    }

    public function testPreviewWarmsWithTheDraftData(): void
    {
        $area = $this->area([['url' => 'cb-link:page:1'], ['url' => 'cb-link:page:1']]);
        $blocks = $this->blocks($area);
        $blocks[1]->setDraftData(['url' => 'cb-link:page:42']);
        $resolver = $this->resolver();

        $resolver->resolve($blocks[0], RenderContext::forPreview(), ['url' => 'cb-link:page:1']);
        $resolver->resolve($blocks[1], RenderContext::forPreview(), ['url' => 'cb-link:page:42']);

        $this->assertSame([['1', '42']], $this->pages->resolveCalls);
    }

    /** @param list<array<string, mixed>> $blocksData */
    private function area(array $blocksData): ContentArea
    {
        $area = new ContentArea();
        (new \ReflectionProperty(ContentArea::class, 'id'))->setValue($area, 7);
        $section = new Section();
        $area->addSection($section);
        $column = new Column();
        $section->addColumn($column);
        foreach ($blocksData as $data) {
            $block = new Block();
            $block->setType('button');
            $block->setPublishedData($data);
            $column->addBlock($block);
        }

        return $area;
    }

    /** @return list<Block> */
    private function blocks(ContentArea $area): array
    {
        return array_values($area->getSections()->first()->getColumns()->first()->getBlocks()->toArray());
    }
}
