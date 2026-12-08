<?php

declare(strict_types=1);

namespace ContentBlocks\Kit\Tests\Icon;

use ContentBlocks\Kit\Icon\SvgIconRenderer;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

final class SvgIconRendererTest extends TestCase
{
    private const SVG = '<svg viewBox="0 0 9 9"><path d="M0 0h9"/></svg>';

    public function testEachRenderHasItsOwnMaskIdEvenFromTheCache(): void
    {
        $storage = new ArrayFileStorage(['/u/a.svg' => self::SVG]);
        $renderer = new SvgIconRenderer($storage, new ArrayAdapter());

        $ids = [];
        foreach ([$renderer->renderStored('/u/a.svg', 48), $renderer->renderStored('/u/a.svg', 48)] as $svg) {
            $this->assertSame(1, preg_match('/<mask id="([\w-]+)"/', $svg, $m));
            $this->assertStringContainsString('mask="url(#' . $m[1] . ')"', $svg);
            $ids[] = $m[1];
        }

        $this->assertNotSame($ids[0], $ids[1]);
        $this->assertSame(1, $storage->reads);
    }

    public function testWhatCannotBeDrawnIsEmptyAndNotCached(): void
    {
        $storage = new ArrayFileStorage(['/u/empty.svg' => '']);
        $renderer = new SvgIconRenderer($storage, new ArrayAdapter());

        $this->assertSame('', $renderer->renderStored('/etc/passwd', 48));
        $this->assertSame(0, $storage->reads, 'a path outside the storage is never read');
        $this->assertSame('', $renderer->renderStored('/u/gone.svg', 48));
        $this->assertSame('', $renderer->renderStored('/u/empty.svg', 48));
        $this->assertSame('', $renderer->renderStored('/u/empty.svg', 48));
        $this->assertSame(3, $storage->reads);
    }

    public function testAHostSvgTakesASizeAndAnEscapedClass(): void
    {
        $svg = (new SvgIconRenderer(new ArrayFileStorage([])))->render(self::SVG, 20, 'a$1 "\1><b>');

        $this->assertStringStartsWith(
            '<svg class="a$1 &quot;\1&gt;&lt;b&gt;" width="20" height="20" xmlns=',
            $svg,
        );
    }
}
