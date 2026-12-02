<?php

declare(strict_types=1);

namespace ContentBlocks\Section;

/**
 * `content_blocks.section.gutter`: the inline padding every section gets.
 *
 * @see docs/internals/rendering.md#the-section-gutter
 */
final class SectionGutter
{
    private function __construct()
    {
    }

    /** A length, a math function or a var(): nothing that ends the rule. */
    public static function isValid(string $value): bool
    {
        return preg_match('/^[A-Za-z0-9.,%() +*\/-]{1,100}$/D', $value) === 1
            && trim($value) !== '';
    }
}
