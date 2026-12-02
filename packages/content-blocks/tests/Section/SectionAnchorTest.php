<?php

declare(strict_types=1);

namespace ContentBlocks\Tests\Section;

use ContentBlocks\Section\SectionAnchor;
use ContentBlocks\Section\SectionGutter;
use PHPUnit\Framework\TestCase;

final class SectionAnchorTest extends TestCase
{
    public function testAPastedHashAndSpacesAreCleanedAway(): void
    {
        $this->assertSame('Our-prices', SectionAnchor::clean('  #Our prices '));
        $this->assertNull(SectionAnchor::clean('  '));
        $this->assertNull(SectionAnchor::clean(['x']));
    }

    public function testAnAnchorIsALetterThenLettersDigitsDashesOrUnderscores(): void
    {
        $this->assertTrue(SectionAnchor::isValid('faq_2-b'));
        $this->assertFalse(SectionAnchor::isValid('2faq'));
        $this->assertFalse(SectionAnchor::isValid('prix-été'));
        $this->assertFalse(SectionAnchor::isValid("faq\n"));
        $this->assertFalse(SectionAnchor::isValid(str_repeat('a', 65)));
    }

    public function testSettingsAreReadDefensively(): void
    {
        $this->assertSame('faq', SectionAnchor::fromSettings(['anchor' => '#faq']));
        $this->assertNull(SectionAnchor::fromSettings(['anchor' => '"><script>']));
        $this->assertNull(SectionAnchor::fromSettings([]));
    }

    public function testAGutterIsALengthNeverSomethingThatEndsTheRule(): void
    {
        foreach (['1rem', '0', 'clamp(1rem, 4vw, 2rem)', 'var(--gutter)', 'calc(5% + 8px)'] as $ok) {
            $this->assertTrue(SectionGutter::isValid($ok), $ok);
        }
        foreach (['', ' ', '1rem;color:red', '1rem}', 'url("x")', "1rem\n"] as $bad) {
            $this->assertFalse(SectionGutter::isValid($bad), $bad);
        }
    }
}
