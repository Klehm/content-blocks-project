<?php

declare(strict_types=1);

namespace ContentBlocks\Kit\Tests\Style;

use ContentBlocks\Kit\Style\CornerRadius;
use PHPUnit\Framework\TestCase;

final class CornerRadiusTest extends TestCase
{
    public function testADesktopRadiusIsOneValueInCornerOrder(): void
    {
        $this->assertSame(
            ['' => '24px 0px 8px 0px'],
            CornerRadius::values(['desktop' => ['top' => 24, 'bottom' => 8, 'linked' => false]]),
        );
    }

    public function testASmallerViewportInheritsEachCornerItLeavesEmpty(): void
    {
        $this->assertSame(
            ['' => '24px 24px 24px 24px', '-m' => '0px 0px 24px 24px'],
            CornerRadius::values([
                'desktop' => ['top' => 24, 'right' => 24, 'bottom' => 24, 'left' => 24],
                'tablet' => ['top' => 24],
                'mobile' => ['top' => 0, 'right' => 0],
            ]),
            'a tablet repeating the desktop says nothing',
        );
    }

    public function testAViewportWithNothingSetKeepsTheStylesheetDefault(): void
    {
        $this->assertSame(['-m' => '12px 0px 0px 0px'], CornerRadius::values(['mobile' => ['top' => 12]]));
        $this->assertSame([], CornerRadius::values(['desktop' => ['linked' => true]]));
        $this->assertSame([], CornerRadius::values(null));
    }

    public function testACornerIsAWholeNumberCappedAt200(): void
    {
        $this->assertSame(
            ['' => '200px 4px 0px 0px'],
            CornerRadius::values(['desktop' => ['top' => 900, 'right' => '4', 'bottom' => 'x;color:red', 'left' => -2]]),
        );
    }

    public function testOneSetOfCornersIsTheShapeStoredBefore(): void
    {
        $older = ['top' => 18, 'right' => 18, 'bottom' => 18, 'left' => 18, 'linked' => true];

        $this->assertSame(['desktop' => $older], CornerRadius::responsive($older));
        $this->assertSame(['' => '18px 18px 18px 18px'], CornerRadius::values($older));
        $this->assertSame(['mobile' => ['top' => 1]], CornerRadius::responsive(['mobile' => ['top' => 1]]));
    }
}
