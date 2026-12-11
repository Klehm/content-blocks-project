<?php

declare(strict_types=1);

namespace ContentBlocks\Tests\Section;

use ContentBlocks\Section\SectionWidth;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SectionWidthTest extends TestCase
{
    /**
     * @return iterable<string, array{array<string, mixed>, string, ?int}>
     */
    public static function widths(): iterable
    {
        yield 'centered with a value' => [['widthMode' => 'centered', 'maxWidth' => 900], 'full', 900];
        yield 'centered on the default' => [['widthMode' => 'centered'], 'full', 1100];
        yield '0 is no cap' => [['widthMode' => 'centered', 'maxWidth' => 0], 'full', null];
        yield 'a non-integer is no cap' => [['widthMode' => 'centered', 'maxWidth' => null], 'full', null];
        yield 'full width' => [['widthMode' => 'full', 'maxWidth' => 900], 'full', null];
        yield 'no mode, full by default' => [['maxWidth' => 900], 'full', null];
        yield 'no mode, centered by default' => [[], 'centered', 1100];
    }

    /** @param array<string, mixed> $settings */
    #[DataProvider('widths')]
    public function testTheRowCap(array $settings, string $defaultMode, ?int $expected): void
    {
        $this->assertSame($expected, SectionWidth::maxWidth($settings, 1100, $defaultMode));
    }

    public function testCenteredFollowsTheDefaultMode(): void
    {
        $this->assertTrue(SectionWidth::isCentered([], 'centered'));
        $this->assertFalse(SectionWidth::isCentered([]));
        $this->assertFalse(SectionWidth::isCentered(['widthMode' => 'full'], 'centered'));
    }
}
