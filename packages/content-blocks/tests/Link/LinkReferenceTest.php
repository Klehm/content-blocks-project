<?php

declare(strict_types=1);

namespace ContentBlocks\Tests\Link;

use ContentBlocks\Link\LinkReference;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LinkReferenceTest extends TestCase
{
    public function testATokenRoundTrips(): void
    {
        $reference = LinkReference::create('page', 42, 'contact');

        $this->assertSame('cb-link:page:42#contact', $reference->token());
        $parsed = LinkReference::parse($reference->token());
        $this->assertNotNull($parsed);
        $this->assertSame(['page', '42', 'contact'], [$parsed->provider, $parsed->id, $parsed->fragment]);
        $this->assertSame('page:42', $parsed->key());
    }

    public function testAnIdHoldingSeparatorsIsEncoded(): void
    {
        $reference = LinkReference::create('product', 'SKU:1/2 b');

        $this->assertSame('cb-link:product:SKU%3A1%2F2%20b', $reference->token());
        $this->assertSame('SKU:1/2 b', LinkReference::parse($reference->token())?->id);
    }

    /** @return iterable<string, array{mixed}> */
    public static function notATokenProvider(): iterable
    {
        yield 'a url' => ['https://example.com/a'];
        yield 'a path' => ['/about'];
        yield 'empty' => [''];
        yield 'not a string' => [42];
        yield 'no id' => ['cb-link:page:'];
        yield 'bad provider' => ['cb-link:Page:1'];
        yield 'bad fragment' => ['cb-link:page:1#a b'];
        yield 'quote in fragment' => ['cb-link:page:1#a"b'];
    }

    #[DataProvider('notATokenProvider')]
    public function testAnythingElseDoesNotParse(mixed $value): void
    {
        $this->assertNull(LinkReference::parse($value));
    }

    public function testAMalformedTokenStillClaimsToBeOne(): void
    {
        $this->assertTrue(LinkReference::isToken('cb-link:Page:1'));
        $this->assertFalse(LinkReference::isToken('/about'));
    }

    public function testCreateRefusesABadProvider(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        LinkReference::create('Pages', 1);
    }

    public function testCreateRefusesABadFragment(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        LinkReference::create('page', 1, 'a b');
    }

    public function testTheTokenFragmentReplacesTheUrlOne(): void
    {
        $reference = LinkReference::create('page', 1, 'pricing');

        $this->assertSame('/a#pricing', $reference->url('/a'));
        $this->assertSame('/a?x=1#pricing', $reference->url('/a?x=1#top'));
        $this->assertSame('/a#top', LinkReference::create('page', 1)->url('/a#top'));
    }
}
