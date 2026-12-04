<?php

declare(strict_types=1);

namespace ContentBlocks\Tests\Section;

use ContentBlocks\Section\ColumnSettings;
use PHPUnit\Framework\TestCase;

final class ColumnSettingsTest extends TestCase
{
    public function testKnownKeysOnlyAndATrimmedLabel(): void
    {
        $this->assertSame(
            ['label' => 'Specs'],
            ColumnSettings::sanitize(['label' => '  Specs ', 'onclick' => 'x', 'styling' => []]),
        );
    }

    /** Clipboard, import and templates all hand over untrusted payloads. */
    public function testMalformedPayloadsComeOutEmpty(): void
    {
        $this->assertSame([], ColumnSettings::sanitize(null));
        $this->assertSame([], ColumnSettings::sanitize('label'));
        $this->assertSame([], ColumnSettings::sanitize(['label' => ['nested']]));
        $this->assertSame([], ColumnSettings::sanitize(['label' => '   ']));
    }

    public function testTheLabelIsCappedWithoutSplittingACharacter(): void
    {
        $label = ColumnSettings::sanitize(['label' => str_repeat('é', 150)])['label'];

        $this->assertSame(ColumnSettings::LABEL_MAX_LENGTH, mb_strlen($label));
        $this->assertTrue(mb_check_encoding($label, 'UTF-8'));
    }

    public function testLabelReadsNullWhenAbsentOrBlank(): void
    {
        $this->assertSame('Tab', ColumnSettings::label(['label' => 'Tab']));
        $this->assertNull(ColumnSettings::label([]));
        $this->assertNull(ColumnSettings::label(['label' => ' ']));
        $this->assertNull(ColumnSettings::label(['label' => 3]));
    }

    public function testStylingKeepsKnownKeysAndWellFormedValues(): void
    {
        $settings = ColumnSettings::sanitize([
            'label' => 'A',
            'styling' => [
                'padding' => [
                    'desktop' => ['top' => 20, 'right' => -4, 'bottom' => '8', 'left' => 20, 'linked' => false],
                    'tablet' => 'x',
                    'mobile' => [],
                ],
                'backgroundColor' => ' #1e293b ',
                'backgroundImage' => '/uploads/a.jpg',
                'overlayOpacity' => 40,
                'borderRadius' => -1,
                'verticalAlign' => '',
                'margin' => ['desktop' => ['top' => 10]],
                'onclick' => 'x',
            ],
        ]);

        $this->assertSame([
            'label' => 'A',
            'styling' => [
                'padding' => ['desktop' => ['top' => 20, 'left' => 20, 'linked' => false]],
                'backgroundColor' => '#1e293b',
                'backgroundImage' => '/uploads/a.jpg',
                'overlayOpacity' => 40,
            ],
        ], $settings);
    }

    public function testAWholeFloatCountsAsAnIntegerAFractionDoesNot(): void
    {
        $this->assertSame(['styling' => ['padding' => ['desktop' => ['top' => 24]], 'overlayOpacity' => 40]], ColumnSettings::sanitize(['styling' => [
            'overlayOpacity' => 40.0,
            'borderRadius' => 12.5,
            'padding' => ['desktop' => ['top' => 24.0, 'left' => -1.0]],
        ]]));
    }

    public function testARadiusKeepsItsCornersPerViewport(): void
    {
        $this->assertSame(
            ['styling' => ['borderRadius' => [
                'desktop' => ['top' => 24, 'bottom' => 0, 'linked' => false],
                'mobile' => ['left' => 4],
            ]]],
            ColumnSettings::sanitize(['styling' => ['borderRadius' => [
                'desktop' => ['top' => 24, 'right' => -3, 'bottom' => 0, 'left' => 'x', 'linked' => false],
                'tablet' => [],
                'mobile' => ['left' => 4.0, 'onclick' => 1],
                'print' => ['top' => 1],
            ]]]),
        );
    }

    public function testARadiusStoredForEveryViewportReadsAsTheDesktopOne(): void
    {
        $this->assertSame(
            ['styling' => ['borderRadius' => ['desktop' => ['top' => 8, 'right' => 8, 'bottom' => 8, 'left' => 8, 'linked' => true]]]],
            ColumnSettings::sanitize(['styling' => ['borderRadius' => 8]]),
            'a number',
        );
        $this->assertSame(
            ['styling' => ['borderRadius' => ['desktop' => ['top' => 8, 'left' => 2]]]],
            ColumnSettings::sanitize(['styling' => ['borderRadius' => ['top' => 8, 'left' => 2]]]),
            'one set of corners',
        );
    }

    public function testStylingReadsAnEmptyArrayWhenAbsentOrMalformed(): void
    {
        $this->assertSame(['verticalAlign' => 'end'], ColumnSettings::styling(['styling' => ['verticalAlign' => 'end']]));
        $this->assertSame([], ColumnSettings::styling([]));
        $this->assertSame([], ColumnSettings::styling(['styling' => 'red']));
    }
}
