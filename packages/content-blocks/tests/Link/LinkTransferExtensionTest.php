<?php

declare(strict_types=1);

namespace ContentBlocks\Tests\Link;

use ContentBlocks\Asset\AssetReferenceCollector;
use ContentBlocks\Asset\AssetResolverInterface;
use ContentBlocks\Entity\Block;
use ContentBlocks\Entity\ContentArea;
use ContentBlocks\Link\LinkProviderRegistry;
use ContentBlocks\Link\LinkResolver;
use ContentBlocks\Link\LinkTransferExtension;
use ContentBlocks\Rendering\RenderMode;
use ContentBlocks\Transfer\AssetRewriter;
use ContentBlocks\Transfer\AssetTokenizer;
use PHPUnit\Framework\TestCase;

/**
 * An export carries what each reference pointed at; an import falls back on it
 * for the ids the importing site does not know.
 */
final class LinkTransferExtensionTest extends TestCase
{
    private function extension(FakeLinkProvider $pages): LinkTransferExtension
    {
        return new LinkTransferExtension(new LinkResolver(new LinkProviderRegistry([$pages])));
    }

    /** @param array<string, mixed> $data */
    private function block(array $data, bool $published = false): Block
    {
        $block = new Block();
        $published ? $block->setPublishedData($data) : $block->setDraftData($data);

        return $block;
    }

    private function tokenizer(): AssetTokenizer
    {
        $assets = $this->createStub(AssetResolverInterface::class);

        return new AssetTokenizer(new AssetReferenceCollector($assets), $assets);
    }

    public function testAnExportCarriesTheUrlAndLabelOfEachTarget(): void
    {
        $pages = new FakeLinkProvider();
        $fragment = $this->extension($pages)->export(new ContentArea(), [
            's0.c0.b0' => $this->block(['url' => 'cb-link:page:42#team']),
            's0.c0.b1' => $this->block([
                'content' => '<a href="cb-link:page:1">Home</a> <a href="cb-link:page:7">x</a>',
            ], published: true),
        ], $this->tokenizer());

        $this->assertSame(['targets' => [
            'page:1' => ['url' => '/home', 'label' => 'Home'],
            'page:42' => ['url' => '/about', 'label' => 'About'],
        ]], $fragment);
        $this->assertSame(RenderMode::PREVIEW, $pages->contexts[0]->mode);
    }

    public function testAnExportWithoutReferencesCarriesNothing(): void
    {
        $pages = new FakeLinkProvider();
        $fragment = $this->extension($pages)->export(new ContentArea(), [
            's0.c0.b0' => $this->block(['url' => 'https://example.com/']),
        ], $this->tokenizer());

        $this->assertSame([], $fragment);
        $this->assertSame([], $pages->resolveCalls);
    }

    public function testAnUnknownIdFallsBackOnTheUrlItHad(): void
    {
        // The importing site knows page 1, not page 42.
        $here = new FakeLinkProvider(pages: ['1' => 'accueil']);
        $field = $this->block(['url' => 'cb-link:page:42#team', 'home' => 'cb-link:page:1']);
        $html = $this->block(['content' => '<p><a href="cb-link:page:42">About</a></p>']);
        $untouched = $this->block(['url' => 'cb-link:page:1', 'other' => 'cb-link:page:9']);

        $this->extension($here)->import(new ContentArea(), [
            'a' => $field,
            'b' => $html,
            'c' => $untouched,
        ], ['targets' => [
            'page:1' => ['url' => '/home', 'label' => 'Home'],
            'page:42' => ['url' => 'https://staging.example/about', 'label' => 'About'],
        ]], new AssetRewriter());

        $this->assertSame([
            'url' => 'https://staging.example/about#team',
            'home' => 'cb-link:page:1',
        ], $field->getDraftData());
        $this->assertSame(
            ['content' => '<p><a href="https://staging.example/about">About</a></p>'],
            $html->getDraftData(),
        );
        $this->assertSame(['url' => 'cb-link:page:1', 'other' => 'cb-link:page:9'], $untouched->getDraftData());
    }

    public function testAFragmentUrlALinkCouldNotCarryIsIgnored(): void
    {
        $block = $this->block(['url' => 'cb-link:page:42', 'b' => 'cb-link:page:43']);

        $this->extension(new FakeLinkProvider(pages: []))->import(new ContentArea(), ['a' => $block], [
            'targets' => [
                'page:42' => ['url' => 'javascript:alert(1)'],
                'page:43' => 'not a target',
                7 => ['url' => '/seven'],
            ],
        ], new AssetRewriter());

        $this->assertSame(['url' => 'cb-link:page:42', 'b' => 'cb-link:page:43'], $block->getDraftData());
    }
}
