<?php

declare(strict_types=1);

namespace ContentBlocks\Tests\Transfer;

use ContentBlocks\Transfer\ExportFilename;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ExportFilenameTest extends TestCase
{
    /** @return iterable<string, array{string, ?string}> */
    public static function names(): iterable
    {
        yield 'plain' => ['home', 'home.zip'];
        yield 'extension already there' => ['home.ZIP', 'home.zip'];
        yield 'inner dots' => ['v1.2', 'v1.2.zip'];
        yield 'accents and spaces' => ['Été  2026', 'Été 2026.zip'];
        yield 'reserved characters' => ['A/B : "C"?', 'A-B-C.zip'];
        yield 'path traversal' => ['../../etc/passwd', 'etc-passwd.zip'];
        yield 'header injection' => ["a\r\nSet-Cookie: b", 'a Set-Cookie-b.zip'];
        yield 'too long' => [str_repeat('é', 300), str_repeat('é', 120) . '.zip'];
        yield 'blank' => ['  ', null];
        yield 'only the extension' => ['.zip', null];
        yield 'nothing usable' => ['///', null];
        yield 'invalid UTF-8' => ["\xff\xfe", null];
    }

    #[DataProvider('names')]
    public function testClean(string $name, ?string $expected): void
    {
        $this->assertSame($expected, ExportFilename::clean($name));
    }

    public function testAnAsciiNameIsSentAlone(): void
    {
        $this->assertSame('attachment; filename="home page.zip"', ExportFilename::disposition('home page.zip'));
    }

    public function testAccentsTravelEncodedBesideAnAsciiName(): void
    {
        $this->assertSame(
            "attachment; filename=\"Ete.zip\"; filename*=UTF-8''%C3%89t%C3%A9.zip",
            ExportFilename::disposition('Été.zip'),
        );
    }

    public function testAPercentSignIsKeptInTheEncodedNameOnly(): void
    {
        $this->assertSame(
            "attachment; filename=\"50_ off.zip\"; filename*=UTF-8''50%25%20off.zip",
            ExportFilename::disposition('50% off.zip'),
        );
    }
}
