<?php

declare(strict_types=1);

namespace ContentBlocks\Kit\Tests\Icon;

use ContentBlocks\Kit\Icon\InvalidSvgIconException;
use ContentBlocks\Kit\Icon\SvgIconNormalizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SvgIconNormalizerTest extends TestCase
{
    public function testTheDrawingIsAMaskOverCurrentColor(): void
    {
        $svg = self::svg('<path d="M0 0h10" stroke="#1D1E21"/><rect width="5" height="5" fill="white"/>');

        $this->assertStringContainsString('viewBox="0 0 64 64"', $svg);
        $this->assertStringContainsString(
            'fill="currentColor" mask="url(#' . SvgIconNormalizer::ID_PLACEHOLDER . ')"',
            $svg,
        );
        $this->assertStringContainsString('<path d="M0 0h10" stroke="#ffffff">', $svg);
        $this->assertStringContainsString('<rect width="5" height="5" fill="#000000">', $svg);
        $this->assertNotFalse(simplexml_load_string($svg), 'well-formed, so usable outside HTML too');
    }

    public function testScriptsHandlersAndForeignContentAreDropped(): void
    {
        $svg = self::svg(
            '<script>alert(2)</script><a href="javascript:alert(3)"><path d="M1 1"/></a>'
            . '<foreignObject><div>x</div></foreignObject>'
            . '<path d="M0 0h10" onclick="alert(4)" clip-path="url(#x)" style="stroke-width:url(#x);fill:#000"/>'
            . '<path d="&quot;&gt;&lt;b&gt;evil" fill="&quot;evil"/>',
            'viewBox="0 0 10 10" onload="alert(1)"',
        );

        foreach (['onload', 'script', 'alert', 'href', 'foreignObject', 'onclick', 'url(#x)', 'evil'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $svg);
        }
        $this->assertStringContainsString('<path d="M0 0h10" fill="#ffffff">', $svg);
        $this->assertStringContainsString('<g><path d="M1 1">', $svg, 'a link keeps what it draws');
    }

    public function testViewBoxFallsBackToWidthAndHeight(): void
    {
        $this->assertStringContainsString('viewBox="0 0 24 12"', self::svg('<path d="M0 0"/>', 'width="24px" height="12"'));
    }

    /** @return iterable<string, array{string, string}> */
    public static function paints(): iterable
    {
        yield 'none' => ['none', 'none'];
        yield 'transparent' => ['transparent', 'none'];
        yield 'rgba, alpha 0' => ['rgba(0, 0, 0, 0)', 'none'];
        yield 'modern rgb, alpha 0' => ['rgb(0 0 0 / 0%)', 'none'];
        yield '#rgba, alpha 0' => ['#0000', 'none'];
        yield '#rrggbbaa, alpha 0' => ['#ffffff00', 'none'];
        yield 'half transparent' => ['rgba(0,0,0,.5)', 'rgba(255,255,255,0.5)'];
        yield 'short white' => ['#FFF', '#000000'];
        yield '#rgba white' => ['#ffff', '#000000'];
        yield 'rgb white' => ['rgb(255,255,255)', '#000000'];
        yield 'percentage white' => ['rgb(100%,100%,100%)', '#000000'];
        yield 'currentColor' => ['currentColor', '#ffffff'];
        yield 'gradient' => ['url(#gradient)', '#ffffff'];
        yield 'unread name' => ['rebeccapurple', '#ffffff'];
    }

    #[DataProvider('paints')]
    public function testAPaintBecomesAnOpacity(string $paint, string $expected): void
    {
        // The stroke keeps the shape drawn, and a dark ink on the page.
        $svg = self::svg(sprintf('<path d="M0 0h1" fill="%s" stroke="#000"/>', $paint));

        $this->assertStringContainsString(sprintf('<path d="M0 0h1" fill="%s"', $expected), $svg);
    }

    // Figma puts fill="none" on the root: a dropped paint lost the shape.
    public function testAGradientShapeSurvivesAnUnfilledRoot(): void
    {
        $svg = self::svg('<path d="M0 0h1" fill="url(#a)"/>', 'viewBox="0 0 9 9" fill="none"');

        $this->assertStringContainsString('<g fill="none"><path d="M0 0h1" fill="#ffffff">', $svg);
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function lightDrawings(): iterable
    {
        yield 'white alone' => ['#fff', '#fff', '#ffffff'];
        yield 'light grey, white holes' => ['#ddd', '#fff', '#000000'];
        yield 'mid grey, white holes' => ['#999', '#fff', '#000000'];
    }

    #[DataProvider('lightDrawings')]
    public function testTheDarkestInkIsAlwaysOpaque(string $ink, string $other, string $otherMask): void
    {
        $svg = self::svg(sprintf('<path d="M1" fill="%s"/><path d="M2" fill="%s"/>', $ink, $other));

        $this->assertStringContainsString('<path d="M1" fill="#ffffff">', $svg);
        $this->assertStringContainsString(sprintf('<path d="M2" fill="%s">', $otherMask), $svg);
    }

    public function testAShapeWithNoFillCountsAsBlackInk(): void
    {
        $svg = self::svg('<path d="M1"/><path d="M2" fill="#fff"/>');

        $this->assertStringContainsString('<path d="M2" fill="#000000">', $svg);
    }

    // An invisible black hit area must not turn a white icon into a hole.
    public function testAnInkNobodySeesIsNotTheDarkest(): void
    {
        $svg = self::svg('<rect width="9" height="9" fill-opacity="0"/><path d="M2" fill="#fff"/>');

        $this->assertStringNotContainsString('<rect width="9"', $svg);
        $this->assertStringContainsString('<path d="M2" fill="#ffffff">', $svg);
    }

    public function testHiddenLayersStayHidden(): void
    {
        $svg = self::svg(
            '<g display="none"><text>x</text><path d="M1"/></g><g style="display:none"><path d="M2"/></g>'
            . '<g visibility="hidden"><path d="M3"/><path d="M4" visibility="visible"/></g>'
            . '<path d="M5" opacity="0"/>',
        );

        preg_match_all('/d="(M\d)"/', $svg, $m);
        $this->assertSame(['M4'], $m[1]);
    }

    public function testRootPresentationIsKept(): void
    {
        $svg = self::svg(
            '<path d="M1"/>',
            'viewBox="0 0 9 9" width="50" fill="none" stroke="#000" stroke-miterlimit="10" stroke-dasharray="2 1" opacity=".5"',
        );

        foreach (['stroke-miterlimit="10"', 'stroke-dasharray="2 1"', 'opacity=".5"', 'fill="none"'] as $kept) {
            $this->assertStringContainsString($kept, $svg);
        }
        $this->assertStringNotContainsString('width="50"', $svg);
    }

    public function testStyleWinsOverTheAttribute(): void
    {
        $svg = self::svg('<path d="M1" fill="#000" style="fill:none !important;stroke:#000"/>');

        $this->assertStringContainsString('<path d="M1" fill="none" stroke="#ffffff">', $svg);
    }

    public function testEditorMetadataAndUnusedDefinitionsAreIgnored(): void
    {
        // Illustrator writes its namespaces as entities, and wraps the drawing
        // in a <switch>; Inkscape leaves an empty <style>.
        $svg = (new SvgIconNormalizer())->normalize(
            '<?xml version="1.0"?><!DOCTYPE svg [<!ENTITY ns_svg "http://www.w3.org/2000/svg">]>'
            . '<svg xmlns="&ns_svg;" xmlns:s="urn:editor" viewBox="0 0 9 9"><style> </style><s:path d="M9"/>'
            . '<defs><image/><path d="M8"/></defs><clipPath id="c"><rect width="9" height="9"/></clipPath>'
            . '<switch><foreignObject/><g clip-path="url(#c)"><path d="M1" s:d="M7"/></g></switch></svg>',
        );

        preg_match_all('/d="(M\d)"/', $svg, $m);
        $this->assertSame(['M1'], $m[1]);
    }

    /** @return iterable<string, array{string, string}> */
    public static function refused(): iterable
    {
        $in = static fn (string $body, string $root = 'viewBox="0 0 9 9"'): string => "<svg $root>$body</svg>";

        yield 'empty file' => ['', 'invalid'];
        yield 'not xml' => ['not an svg', 'invalid'];
        yield 'not svg' => ['<html><body/></html>', 'invalid'];
        yield 'no size' => [$in('<path d="M0 0"/>', ''), 'invalid'];
        yield 'relative size' => [$in('<path d="M0 0"/>', 'width="100%" height="100%"'), 'invalid'];
        yield 'zero viewBox' => [$in('<path d="M0 0"/>', 'viewBox="0 0 0 0"'), 'invalid'];
        yield 'infinite viewBox' => [$in('<path d="M0 0"/>', 'viewBox="0 0 1e999 9"'), 'invalid'];
        yield 'script only' => [$in('<script>alert(1)</script>'), 'empty'];
        yield 'empty group' => [$in('<g></g>'), 'empty'];
        yield 'nothing painted' => [$in('<path d="M0 0" fill="none"/>'), 'empty'];
        yield 'style sheet' => [$in('<defs><style>.a{fill:none}</style></defs><path class="a"/>'), 'stylesheet'];
        yield 'use' => [$in('<path d="M0 0"/><use href="#a"/>'), 'unsupported'];
        yield 'text' => [$in('<path d="M0 0"/><g><text>A</text></g>'), 'unsupported'];
        yield 'image' => [$in('<path d="M0 0"/><image href="http://example.com/x.png"/>'), 'unsupported'];
        yield 'nested svg' => [$in('<svg viewBox="0 0 1 1"><path d="M0 0"/></svg>'), 'unsupported'];
        yield 'too large' => [$in('<path d="' . str_repeat('M0 0', 30000) . '"/>'), 'too_large'];
        yield 'external entity' => [
            '<!DOCTYPE svg [<!ENTITY x SYSTEM "file:///etc/passwd">]>' . $in('&x;'), 'empty',
        ];
    }

    #[DataProvider('refused')]
    public function testARefusalSaysWhy(string $svg, string $reason): void
    {
        try {
            (new SvgIconNormalizer())->normalize($svg);
            $this->fail('The SVG should be refused.');
        } catch (InvalidSvgIconException $e) {
            $this->assertSame($reason, $e->reason);
        }
    }

    public function testNestedEntitiesDoNotExpand(): void
    {
        $entities = '<!ENTITY a0 "M0 0M0 0M0 0">';
        for ($i = 1; $i < 12; ++$i) {
            $entities .= sprintf('<!ENTITY a%d "%s">', $i, str_repeat(sprintf('&a%d;', $i - 1), 10));
        }

        $this->expectException(InvalidSvgIconException::class);
        (new SvgIconNormalizer())->normalize(
            "<!DOCTYPE svg [$entities]><svg viewBox=\"0 0 9 9\"><path d=\"&a11;\"/></svg>",
        );
    }

    private static function svg(string $body, string $root = 'viewBox="0 0 64 64"'): string
    {
        return (new SvgIconNormalizer())->normalize(
            sprintf('<svg xmlns="http://www.w3.org/2000/svg" %s>%s</svg>', $root, $body),
        );
    }
}
