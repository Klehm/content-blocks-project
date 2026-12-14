<?php

declare(strict_types=1);

namespace ContentBlocks\Tests\Responsive;

use ContentBlocks\Responsive\Responsive;
use PHPUnit\Framework\TestCase;

final class ResponsiveTest extends TestCase
{
    public function testABlankViewportTakesTheOneAbove(): void
    {
        $this->assertSame(
            ['desktop' => 'auto', 'tablet' => 'auto', 'mobile' => 'full'],
            Responsive::resolve(['desktop' => 'auto', 'tablet' => '', 'mobile' => 'full']),
        );
        $this->assertSame(
            ['desktop' => 3, 'tablet' => 2, 'mobile' => 2],
            Responsive::resolve(['desktop' => 3, 'tablet' => 2]),
        );
    }

    // A setting moved to viewports reads what pages already store.
    public function testAPlainValueHoldsForEveryViewport(): void
    {
        $this->assertSame(
            ['desktop' => true, 'tablet' => true, 'mobile' => true],
            Responsive::resolve(true),
        );
        $this->assertSame(
            ['desktop' => 335, 'tablet' => 335, 'mobile' => 335],
            Responsive::resolve(335),
        );
    }

    public function testFalseIsAValueNotABlank(): void
    {
        $this->assertSame(
            ['desktop' => true, 'tablet' => false, 'mobile' => false],
            Responsive::resolve(['desktop' => true, 'tablet' => false, 'mobile' => null]),
        );
    }

    public function testTheDefaultFillsTheDesktop(): void
    {
        $this->assertSame(
            ['desktop' => 'auto', 'tablet' => 'auto', 'mobile' => 'full'],
            Responsive::resolve(['mobile' => 'full'], null, 'auto'),
        );
        $this->assertSame(
            ['desktop' => 'auto', 'tablet' => 'auto', 'mobile' => 'auto'],
            Responsive::resolve(null, null, 'auto'),
        );
    }

    public function testWithoutInheritanceABlankStaysBlank(): void
    {
        $this->assertSame(
            ['desktop' => 3, 'tablet' => null, 'mobile' => 1],
            Responsive::resolve(['desktop' => 3, 'mobile' => 1], inherit: false),
        );
    }

    // Stored data is of unknown age: what the reader refuses is a blank.
    public function testNormalizeDropsWhatItRefuses(): void
    {
        $choice = static fn (mixed $v): ?string => \in_array($v, ['auto', 'full'], true) ? $v : null;

        $this->assertSame(
            ['desktop' => 'auto', 'tablet' => 'auto', 'mobile' => 'full'],
            Responsive::resolve(['desktop' => 'wide', 'tablet' => 7, 'mobile' => 'full'], $choice, 'auto'),
        );
    }

    public function testSplitAndIsEmpty(): void
    {
        $this->assertSame(['desktop' => 4, 'tablet' => null, 'mobile' => null], Responsive::split(4));
        $this->assertSame(['desktop' => null, 'tablet' => null, 'mobile' => 2], Responsive::split(['mobile' => 2, 'x' => 1]));
        $this->assertTrue(Responsive::isEmpty(['desktop' => '', 'tablet' => null, 'mobile' => []]));
        $this->assertFalse(Responsive::isEmpty(['mobile' => false]));
        $this->assertTrue(Responsive::isEmpty(null));
    }

    public function testCssVariablesOnePerViewport(): void
    {
        $this->assertSame(
            '--cb-h-d: 335px; --cb-h-t: 335px; --cb-h-m: 220px',
            Responsive::cssVariables('--cb-h', ['desktop' => 335, 'mobile' => 220], 'px'),
        );
        $this->assertSame(
            '--c-d: #fff; --c-t: #fff; --c-m: 50%',
            Responsive::cssVariables('--c', ['desktop' => '#fff', 'mobile' => '50%'], 'px'),
        );
    }

    public function testCssVariablesLeaveOutWhatCouldBreakTheRule(): void
    {
        $this->assertSame('--x-t: 2; --x-m: 2', Responsive::cssVariables('--x', ['desktop' => 'red;}', 'tablet' => 2]));
        $this->assertSame('', Responsive::cssVariables('x', 1));
        $this->assertSame('', Responsive::cssVariables('--x', 1, 'px;'));
        $this->assertSame('', Responsive::cssVariables('--x', null));
    }

    public function testClassesOnePerViewport(): void
    {
        $this->assertSame(
            'btn--w-d-auto btn--w-t-auto btn--w-m-full',
            Responsive::classes('btn--w', ['mobile' => 'full'], 'auto'),
        );
        $this->assertSame('x-d-on x-t-on x-m-off', Responsive::classes('x', ['desktop' => true, 'mobile' => false]));
        $this->assertSame('x-t-ok x-m-ok', Responsive::classes('x', ['desktop' => 'a b', 'tablet' => 'OK']));
        $this->assertSame('', Responsive::classes('"x', 'a'));
    }
}
