<?php

declare(strict_types=1);

namespace ContentBlocks\Rendering;

use ContentBlocks\Entity\Section;

/**
 * Threads a section's settings through every
 * {@see SectionSettingsResolverInterface}. Empty by default.
 */
final class SectionSettingsResolverCollection
{
    /**
     * @param iterable<SectionSettingsResolverInterface> $resolvers
     */
    public function __construct(
        private readonly iterable $resolvers = [],
    ) {
    }

    /**
     * @param array<string, mixed> $settings
     *
     * @return array<string, mixed>
     */
    public function resolve(Section $section, RenderContext $context, array $settings): array
    {
        foreach ($this->resolvers as $resolver) {
            $settings = $resolver->resolve($section, $context, $settings);
        }

        return $settings;
    }
}
