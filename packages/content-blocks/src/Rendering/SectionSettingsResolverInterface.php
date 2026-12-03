<?php

declare(strict_types=1);

namespace ContentBlocks\Rendering;

use ContentBlocks\Entity\Section;

/**
 * Extension point for what a section renders with: its tab title, today.
 * Autoconfigured; runs in tag priority order over the section's settings.
 *
 * @see docs/internals/rendering.md#section-tabs
 */
interface SectionSettingsResolverInterface
{
    /**
     * @param array<string, mixed> $settings so far: the section's own, draft
     *                                       or published by the context's
     *                                       mode, its style preset merged
     *
     * @return array<string, mixed>
     */
    public function resolve(Section $section, RenderContext $context, array $settings): array;
}
