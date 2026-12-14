<?php

declare(strict_types=1);

namespace ContentBlocks\Tests\Block;

use ContentBlocks\Block\StylingBlockDecorator;
use ContentBlocks\Entity\Block;
use ContentBlocks\Palette\ColorPaletteRegistry;
use ContentBlocks\Palette\ConfigColorPaletteProvider;
use PHPUnit\Framework\TestCase;

final class StylingBlockDecoratorTest extends TestCase
{
    public function testEmptyDataProduceNoDecoration(): void
    {
        $decoration = (new StylingBlockDecorator())->decorate([], new Block());

        $this->assertSame([], $decoration->classes);
        $this->assertSame([], $decoration->inlineStyles);
    }

    // An import or a template bypasses the form: the value is checked again.
    public function testABackgroundColorCarryingDeclarationsIsDropped(): void
    {
        $decoration = (new StylingBlockDecorator())->decorate(
            ['styling' => ['backgroundColor' => 'red;background:url(//evil/x)']],
            new Block(),
        );

        $this->assertArrayNotHasKey('--cb-b-bg', $decoration->inlineStyles);
    }

    public function testAPaletteSwatchDecidesTheToneOfABareVariable(): void
    {
        $deco = new StylingBlockDecorator(new ColorPaletteRegistry([
            new ConfigColorPaletteProvider([
                ['label' => 'Paper', 'color' => 'var(--paper)', 'swatch' => '#f1f5f9'],
            ]),
        ]));

        $decoration = $deco->decorate(['styling' => ['backgroundColor' => 'var(--paper)']], new Block());

        $this->assertSame('var(--paper)', $decoration->inlineStyles['--cb-b-bg']);
        $this->assertContains('cb-block--bg-light', $decoration->classes);
    }

    public function testPaddingAndMarginEmitVars(): void
    {
        $data = [
            'styling' => [
                'padding' => [
                    'desktop' => ['top' => 10, 'right' => 20, 'bottom' => 10, 'left' => 20, 'linked' => false],
                ],
                'margin' => [
                    'mobile' => ['top' => 5, 'right' => 0, 'bottom' => 5, 'left' => 0, 'linked' => false],
                ],
            ],
        ];

        $decoration = (new StylingBlockDecorator())->decorate($data, new Block());

        $this->assertSame('10px', $decoration->inlineStyles['--cb-b-pad-d-t']);
        $this->assertSame('20px', $decoration->inlineStyles['--cb-b-pad-d-r']);
        $this->assertSame('5px', $decoration->inlineStyles['--cb-b-mar-m-t']);
        // Set, so written, even where it matches the CSS default.
        $this->assertSame('0px', $decoration->inlineStyles['--cb-b-mar-m-r']);
        $this->assertArrayNotHasKey('--cb-b-mar-d-r', $decoration->inlineStyles, 'unset');
        $this->assertContains('cb-block--styled', $decoration->classes);
    }

    public function testAllZeroSpacingIsWrittenAndStyled(): void
    {
        $zero = ['top' => 0, 'right' => 0, 'bottom' => 0, 'left' => 0];
        $decoration = (new StylingBlockDecorator())->decorate(
            ['styling' => ['margin' => ['desktop' => $zero]]],
            new Block(),
        );

        $this->assertSame([
            '--cb-b-mar-d-t' => '0px',
            '--cb-b-mar-d-r' => '0px',
            '--cb-b-mar-d-b' => '0px',
            '--cb-b-mar-d-l' => '0px',
        ], $decoration->inlineStyles);
        $this->assertContains('cb-block--styled', $decoration->classes);
    }

    public function testBackgroundColorEmitsBgVar(): void
    {
        $decoration = (new StylingBlockDecorator())->decorate(
            ['styling' => ['backgroundColor' => '#abc']],
            new Block(),
        );

        $this->assertSame('#abc', $decoration->inlineStyles['--cb-b-bg']);
    }

    public function testMaxWidthEmitsMaxWidthVar(): void
    {
        $decoration = (new StylingBlockDecorator())->decorate(
            ['styling' => ['maxWidth' => ['value' => 720, 'unit' => 'px']]],
            new Block(),
        );

        $this->assertSame('720px', $decoration->inlineStyles['--cb-max-w']);
    }

    public function testMaxWidthIgnoresZeroOrMissing(): void
    {
        $deco = (new StylingBlockDecorator());

        $a = $deco->decorate(['styling' => ['maxWidth' => ['value' => 0, 'unit' => 'px']]], new Block());
        $b = $deco->decorate(['styling' => ['maxWidth' => []]], new Block());

        $this->assertArrayNotHasKey('--cb-max-w', $a->inlineStyles);
        $this->assertArrayNotHasKey('--cb-max-w', $b->inlineStyles);
    }

    public function testBlockStylingDoesNotEmitFlexAlignmentVars(): void
    {
        // verticalAlign / minHeight are section-level concerns — even if
        // a user-extended StylingType somehow leaked these into a block's
        // data, the block decorator must not turn them into CSS vars.
        $decoration = (new StylingBlockDecorator())->decorate(
            ['styling' => [
                'verticalAlign' => 'center',
                'minHeight' => ['value' => 400, 'unit' => 'px'],
            ]],
            new Block(),
        );

        $this->assertArrayNotHasKey('--cb-valign', $decoration->inlineStyles);
        $this->assertArrayNotHasKey('--cb-min-h', $decoration->inlineStyles);
        $this->assertSame([], $decoration->classes);
    }

    public function testAlignSelfEmitsVarWhenMaxWidthIsSet(): void
    {
        $decoration = (new StylingBlockDecorator())->decorate(
            ['styling' => [
                'maxWidth' => ['value' => 720, 'unit' => 'px'],
                'alignSelf' => 'center',
            ]],
            new Block(),
        );

        $this->assertSame('center', $decoration->inlineStyles['--cb-align-self']);
        $this->assertSame('720px', $decoration->inlineStyles['--cb-max-w']);
    }

    public function testAlignSelfMapsKeywordsToFlexValues(): void
    {
        $deco = new StylingBlockDecorator();

        $start = $deco->decorate(
            ['styling' => ['maxWidth' => ['value' => 100, 'unit' => 'px'], 'alignSelf' => 'start']],
            new Block(),
        );
        $end = $deco->decorate(
            ['styling' => ['maxWidth' => ['value' => 100, 'unit' => 'px'], 'alignSelf' => 'end']],
            new Block(),
        );

        $this->assertSame('flex-start', $start->inlineStyles['--cb-align-self']);
        $this->assertSame('flex-end', $end->inlineStyles['--cb-align-self']);
    }

    public function testAlignSelfIsIgnoredWithoutMaxWidth(): void
    {
        // No max-width = block stretches to fill the column, so align-self
        // has no visible effect. We skip the var to keep the inline style
        // minimal.
        $decoration = (new StylingBlockDecorator())->decorate(
            ['styling' => ['alignSelf' => 'center']],
            new Block(),
        );

        $this->assertArrayNotHasKey('--cb-align-self', $decoration->inlineStyles);
        $this->assertSame([], $decoration->classes);
    }

    public function testAlignSelfIgnoresUnknownValues(): void
    {
        $decoration = (new StylingBlockDecorator())->decorate(
            ['styling' => [
                'maxWidth' => ['value' => 720, 'unit' => 'px'],
                'alignSelf' => 'space-between',
            ]],
            new Block(),
        );

        $this->assertArrayNotHasKey('--cb-align-self', $decoration->inlineStyles);
    }

    public function testTheBackgroundToneIsAClass(): void
    {
        $decoration = (new StylingBlockDecorator())
            ->decorate(['styling' => ['backgroundColor' => '#fff']], new Block());

        $this->assertSame(['cb-block--styled', 'cb-block--bg-light'], $decoration->classes);
    }

    /** Alone, it must not add `cb-block--styled`, which zeroes margins. */
    public function testTextAlignIsAClassOfItsOwn(): void
    {
        $decoration = (new StylingBlockDecorator())
            ->decorate(['styling' => ['textAlign' => 'center']], new Block());

        $this->assertSame(['cb-block--text-center'], $decoration->classes);
        $this->assertSame([], $decoration->inlineStyles);
    }

    public function testTextAlignIgnoresUnknownValues(): void
    {
        $decoration = (new StylingBlockDecorator())
            ->decorate(['styling' => ['textAlign' => 'center x']], new Block());

        $this->assertSame([], $decoration->classes);
    }

    public function testTextAlignmentPerViewport(): void
    {
        $decoration = (new StylingBlockDecorator())->decorate(['styling' => [
            'textAlign' => 'center',
            'textAlignTablet' => 'nope',
            'textAlignMobile' => 'start',
        ]], new Block());

        $this->assertSame(['cb-block--text-center', 'cb-block--text-m-start'], $decoration->classes);
    }
}
