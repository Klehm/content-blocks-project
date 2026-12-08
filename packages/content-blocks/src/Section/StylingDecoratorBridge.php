<?php

declare(strict_types=1);

namespace ContentBlocks\Section;

use ContentBlocks\Entity\Section;
use ContentBlocks\Styling\StylingDecoratorInterface;
use ContentBlocks\Styling\StylingTarget;

/**
 * Runs every {@see StylingDecoratorInterface} on a section's `styling`.
 *
 * @internal
 */
final class StylingDecoratorBridge implements SectionDecoratorInterface
{
    /** @param iterable<StylingDecoratorInterface> $decorators */
    public function __construct(
        private readonly iterable $decorators,
    ) {
    }

    public function decorate(array $settings, Section $section): SectionDecoration
    {
        $result = new SectionDecoration();
        $styling = $settings['styling'] ?? null;
        if (!\is_array($styling) || $styling === []) {
            return $result;
        }
        foreach ($this->decorators as $decorator) {
            $own = $decorator->decorate($styling, StylingTarget::Section);
            $result = $result->merge(
                new SectionDecoration($own->classes, $own->attributes, $own->inlineStyles),
            );
        }

        return $result;
    }
}
