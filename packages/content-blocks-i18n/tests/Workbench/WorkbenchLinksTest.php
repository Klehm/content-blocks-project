<?php

declare(strict_types=1);

namespace ContentBlocks\I18n\Tests\Workbench;

use ContentBlocks\I18n\Tests\Fixtures\Entities;
use ContentBlocks\I18n\Workbench\WorkbenchLinks;
use ContentBlocks\Link\LinkContext;
use ContentBlocks\Link\LinkProviderInterface;
use ContentBlocks\Link\LinkProviderRegistry;
use ContentBlocks\Link\LinkResolver;
use ContentBlocks\Link\ResolvedLink;
use ContentBlocks\Rendering\RenderMode;
use PHPUnit\Framework\TestCase;

/**
 * A link row shows the page a reference names, in the target language, and
 * the whole page costs one call per provider.
 */
final class WorkbenchLinksTest extends TestCase
{
    public function testEachReferenceShowsItsPageResolvedOnceForThePage(): void
    {
        $provider = $this->provider();
        $links = new WorkbenchLinks(new LinkResolver($this->registry($provider)), $this->registry($provider));

        $blocks = $links->decorate([
            ['blockId' => 1, 'fields' => [
                $this->field('cb-link:page:4', 'cb-link:page:9#team'),
                ['path' => 'text', 'source' => 'Read', 'value' => null, 'link' => false],
            ]],
            ['blockId' => 2, 'fields' => [$this->field('https://example.com/', null)]],
            ['blockId' => 3, 'fields' => [$this->field('cb-link:page:4', 'cb-link:page:404')]],
        ], Entities::area(7), 'de');

        $this->assertSame(['label' => 'About', 'url' => '/de/about', 'broken' => false], $blocks[0]['fields'][0]['linkSource']);
        $this->assertSame(['label' => 'Team', 'url' => '/de/team#team', 'broken' => false], $blocks[0]['fields'][0]['linkValue']);
        $this->assertArrayNotHasKey('linkSource', $blocks[0]['fields'][1]);
        // A typed URL is shown as text, by the template.
        $this->assertNull($blocks[1]['fields'][0]['linkSource']);
        $this->assertNull($blocks[1]['fields'][0]['linkValue']);
        $this->assertSame(['label' => '404', 'url' => null, 'broken' => true], $blocks[2]['fields'][0]['linkValue']);

        $this->assertCount(1, $provider->calls);
        $this->assertEqualsCanonicalizing(['4', '9', '404'], $provider->calls[0]['ids']);
        $this->assertSame(RenderMode::PREVIEW, $provider->calls[0]['context']->mode);
        $this->assertSame('de', $provider->calls[0]['context']->locale);
    }

    public function testWithoutTheCoreSeamTheRowsAreLeftAsTheyAre(): void
    {
        $blocks = [['blockId' => 1, 'fields' => [$this->field('cb-link:page:4', null)]]];

        $links = new WorkbenchLinks();

        $this->assertSame($blocks, $links->decorate($blocks, Entities::area(7), 'de'));
        $this->assertFalse($links->isEnabled());
    }

    public function testThePickerIsOfferedOnlyWithAProvider(): void
    {
        $this->assertFalse((new WorkbenchLinks(new LinkResolver(), new LinkProviderRegistry()))->isEnabled());
        $this->assertTrue((new WorkbenchLinks(new LinkResolver(), $this->registry($this->provider())))->isEnabled());
    }

    /** @return array<string, mixed> */
    private function field(string $source, ?string $value): array
    {
        return ['path' => 'url', 'source' => $source, 'value' => $value, 'link' => true];
    }

    private function registry(LinkProviderInterface $provider): LinkProviderRegistry
    {
        return new LinkProviderRegistry([$provider]);
    }

    private function provider(): LinkProviderInterface
    {
        return new class () implements LinkProviderInterface {
            /** @var list<array{ids: list<string>, context: LinkContext}> */
            public array $calls = [];

            public function getKey(): string
            {
                return 'page';
            }

            public function getLabel(): string
            {
                return 'Pages';
            }

            public function search(string $query, LinkContext $context, int $limit): array
            {
                return [];
            }

            public function resolveMany(array $ids, LinkContext $context): array
            {
                $this->calls[] = ['ids' => array_values($ids), 'context' => $context];
                $pages = ['4' => 'about', '9' => 'team'];
                $out = [];
                foreach ($ids as $id) {
                    if (isset($pages[$id])) {
                        $out[$id] = new ResolvedLink('/' . $context->locale . '/' . $pages[$id], ucfirst($pages[$id]));
                    }
                }

                return $out;
            }
        };
    }
}
