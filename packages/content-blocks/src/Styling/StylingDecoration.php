<?php

declare(strict_types=1);

namespace ContentBlocks\Styling;

/**
 * Classes, attributes and inline styles a {@see StylingDecoratorInterface}
 * adds to the outer element of a section or a block.
 */
final class StylingDecoration
{
    /**
     * @param list<string>          $classes
     * @param array<string, string> $attributes
     * @param array<string, string> $inlineStyles CSS property => value
     */
    public function __construct(
        public readonly array $classes = [],
        public readonly array $attributes = [],
        public readonly array $inlineStyles = [],
    ) {
    }
}
