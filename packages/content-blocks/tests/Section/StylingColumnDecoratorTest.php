<?php

declare(strict_types=1);

namespace ContentBlocks\Tests\Section;

use ContentBlocks\Image\ImageUrlResolverInterface;
use ContentBlocks\Image\ResolvedImage;
use ContentBlocks\Section\StylingColumnDecorator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class StylingColumnDecoratorTest extends TestCase
{
    public function testNoStylingMeansNoDecorationAndNoWrapper(): void
    {
        $decoration = (new StylingColumnDecorator())->decorate([], 'col-6');

        $this->assertSame([], $decoration->classes);
        $this->assertSame([], $decoration->inlineStyles);
    }

    public function testPaddingIsNamespacedForColumns(): void
    {
        $decoration = (new StylingColumnDecorator())->decorate([
            'padding' => ['desktop' => ['top' => 24, 'right' => 24, 'bottom' => 24, 'left' => 24]],
        ], 'col-6');

        $this->assertSame([StylingColumnDecorator::STYLED], $decoration->classes);
        $this->assertSame('24px', $decoration->inlineStyles['--cb-c-pad-d-t']);
        $this->assertSame('24px', $decoration->inlineStyles['--cb-c-pad-d-l']);
    }

    /** Zero padding still overrides a host's, so the wrapper stays. */
    public function testAnAllZeroPaddingIsStillStyled(): void
    {
        $decoration = (new StylingColumnDecorator())->decorate([
            'padding' => ['desktop' => ['top' => 0, 'right' => 0, 'bottom' => 0, 'left' => 0]],
        ], 'col-6');

        $this->assertSame([StylingColumnDecorator::STYLED], $decoration->classes);
        $this->assertSame('0px', $decoration->inlineStyles['--cb-c-pad-d-l']);
    }

    public function testABackgroundColourSetsItsToneClass(): void
    {
        $decoration = (new StylingColumnDecorator())->decorate(['backgroundColor' => '#1e293b'], 'col-6');

        $this->assertSame('#1e293b', $decoration->inlineStyles['--cb-c-bg']);
        $this->assertSame([StylingColumnDecorator::STYLED, 'cb-col--bg-dark'], $decoration->classes);
    }

    public function testAColourCarryingDeclarationsIsDropped(): void
    {
        $decoration = (new StylingColumnDecorator())->decorate(['backgroundColor' => 'red;display:none'], 'col-6');

        $this->assertSame([], $decoration->classes);
    }

    public function testRadiusIsClampedAndValignMapped(): void
    {
        $decoration = (new StylingColumnDecorator())->decorate([
            'borderRadius' => ['desktop' => ['top' => 900, 'right' => 900, 'bottom' => 900, 'left' => 900]],
            'verticalAlign' => 'center',
        ], 'col-6');

        $this->assertSame('200px', $decoration->inlineStyles['--cb-c-radius']);
        $this->assertSame('center', $decoration->inlineStyles['--cb-c-valign']);
    }

    public function testEachCornerInBorderRadiusOrder(): void
    {
        $decoration = (new StylingColumnDecorator())->decorate([
            'borderRadius' => ['desktop' => ['top' => 24, 'bottom' => 8, 'linked' => false]],
        ], 'col-6');

        $this->assertSame('24px 0px 8px 0px', $decoration->inlineStyles['--cb-c-radius']);
        $this->assertArrayNotHasKey('--cb-c-radius-t', $decoration->inlineStyles);
    }

    public function testASmallerViewportInheritsEachCornerItLeavesEmpty(): void
    {
        $decoration = (new StylingColumnDecorator())->decorate([
            'borderRadius' => [
                'desktop' => ['top' => 24, 'right' => 24, 'bottom' => 24, 'left' => 24],
                'tablet' => ['top' => 24],
                'mobile' => ['top' => 0, 'right' => 0],
            ],
        ], 'col-6');

        $this->assertSame(
            ['--cb-c-radius' => '24px', '--cb-c-radius-m' => '0px 0px 24px 24px'],
            array_intersect_key($decoration->inlineStyles, array_flip(['--cb-c-radius', '--cb-c-radius-t', '--cb-c-radius-m'])),
            'a tablet repeating the desktop says nothing',
        );
    }

    public function testARadiusOnMobileOnlyStillStylesTheColumn(): void
    {
        $decoration = (new StylingColumnDecorator())->decorate([
            'borderRadius' => ['mobile' => ['top' => 12, 'right' => 12, 'bottom' => 12, 'left' => 12]],
        ], 'col-6');

        $this->assertSame([StylingColumnDecorator::STYLED], $decoration->classes);
        $this->assertSame('0px', $decoration->inlineStyles['--cb-c-radius']);
        $this->assertSame('12px', $decoration->inlineStyles['--cb-c-radius-m']);
    }

    public function testUnknownAlignmentAndZeroRadiusEmitNothing(): void
    {
        $decoration = (new StylingColumnDecorator())->decorate([
            'borderRadius' => ['desktop' => ['top' => 0, 'right' => 0, 'linked' => true], 'mobile' => ['top' => 0]],
            'verticalAlign' => 'middle',
        ], 'col-6');

        $this->assertSame([], $decoration->classes);
    }

    public function testABackgroundImageUnderADenseVeilTakesTheVeilsTone(): void
    {
        $decoration = (new StylingColumnDecorator())->decorate([
            'backgroundColor' => '#ffffff',
            'backgroundImage' => '/uploads/a.jpg',
            'backgroundPosition' => 'top',
            'overlayColor' => '#000000',
            'overlayOpacity' => 50,
        ], 'col-6');

        $this->assertSame('url("/uploads/a.jpg")', $decoration->inlineStyles['--cb-c-bg-img']);
        $this->assertSame('top', $decoration->inlineStyles['--cb-c-bg-pos']);
        $this->assertSame('0.5', $decoration->inlineStyles['--cb-c-overlay']);
        $this->assertSame(
            [StylingColumnDecorator::STYLED, 'cb-col--bg-image', 'cb-col--bg-dark'],
            $decoration->classes,
        );
    }

    public function testAScriptedImageUrlIsRefused(): void
    {
        $decoration = (new StylingColumnDecorator())->decorate(['backgroundImage' => 'javascript:alert(1)'], 'col-6');

        $this->assertSame([], $decoration->classes);
    }

    /** @return iterable<string, array{string, int}> */
    public static function spans(): iterable
    {
        yield 'full width' => ['col-12', 1920];
        yield 'half' => ['col-6', 960];
        yield 'a third, floored' => ['col-4', 800];
        yield 'unknown preset' => ['wide', 1920];
    }

    #[DataProvider('spans')]
    public function testTheImageIsAskedAtTheColumnsShare(string $preset, int $width): void
    {
        $resolver = new class () implements ImageUrlResolverInterface {
            public ?int $width = null;

            public function resolve(string $src, ?int $width = null, ?int $height = null): ResolvedImage
            {
                $this->width = $width;

                return new ResolvedImage($src);
            }
        };

        (new StylingColumnDecorator($resolver))->decorate(['backgroundImage' => '/uploads/a.jpg'], $preset);

        $this->assertSame($width, $resolver->width);
    }
}
