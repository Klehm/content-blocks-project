<?php

declare(strict_types=1);

namespace ContentBlocks\Tests\Link;

use ContentBlocks\Link\LinkReference;
use ContentBlocks\Link\LinkTokens;
use PHPUnit\Framework\TestCase;

/**
 * References as whole values and as the `href` of a link in rich text.
 */
final class LinkTokensTest extends TestCase
{
    private const URLS = ['page:4' => '/about', 'page:9' => '/team'];

    public function testItFindsWholeValuesAndLinksInHtml(): void
    {
        $keys = array_map(static fn (LinkReference $r): string => $r->key(), LinkTokens::collect([
            'url' => 'cb-link:page:4',
            'content' => '<p>See <a href="cb-link:page:9#jobs">jobs</a> and '
                . "<a class='x' href='cb-link:area:3'>here</a>.</p>",
            'items' => [['url' => 'https://example.com/', 'label' => 'cb-link: is a prefix']],
        ]));

        $this->assertSame(['page:4', 'page:9', 'area:3'], $keys);
    }

    public function testALinkInHtmlGetsItsUrlAndKeepsItsOtherAttributes(): void
    {
        $data = $this->replace([
            'content' => '<p><a target="_blank" href="cb-link:page:9#jobs" rel="noopener">Jobs</a></p>',
        ]);

        $this->assertSame(
            '<p><a target="_blank" href="/team#jobs" rel="noopener">Jobs</a></p>',
            $data['content'],
        );
    }

    // A dead link is worse than no link: the words stay, the tag goes.
    public function testALinkWhoseTargetIsGoneIsUnwrapped(): void
    {
        $data = $this->replace([
            'content' => '<p>Read <a href="cb-link:page:404"><strong>this</strong></a>, '
                . 'and <a href="cb-link:Bad!:1">that</a>.</p>',
            'url' => 'cb-link:page:404',
        ]);

        $this->assertSame('<p>Read <strong>this</strong>, and that.</p>', $data['content']);
        $this->assertSame('', $data['url']);
    }

    public function testTheUrlIsEscapedForTheAttribute(): void
    {
        $data = LinkTokens::replace(
            ['content' => '<a href="cb-link:page:4">x</a>'],
            static fn (): string => '/search?q="a"&b=1',
        );

        $this->assertSame('<a href="/search?q=&quot;a&quot;&amp;b=1">x</a>', $data['content']);
    }

    public function testHtmlWithNoReferenceIsLeftByteForByte(): void
    {
        $html = '<p><a href="https://example.com/">x</a> cb-link:page:4 in text</p>';

        $this->assertSame(['content' => $html], $this->replace(['content' => $html]));
        $this->assertSame([], LinkTokens::collect(['content' => $html]));
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    private function replace(array $data): array
    {
        return LinkTokens::replace(
            $data,
            static fn (LinkReference $r): ?string => isset(self::URLS[$r->key()]) ? $r->url(self::URLS[$r->key()]) : null,
        );
    }
}
