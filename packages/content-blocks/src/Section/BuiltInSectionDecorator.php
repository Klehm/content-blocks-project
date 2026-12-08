<?php

declare(strict_types=1);

namespace ContentBlocks\Section;

use ContentBlocks\Entity\Section;
use ContentBlocks\Rendering\ViewportVisibility;

/**
 * Maps the built-in section settings (`classes`, `anchor`, `display`, …) to a
 * {@see SectionDecoration}.
 *
 * @see docs/internals/rendering.md#section-decorators-emit-variables
 */
final class BuiltInSectionDecorator implements SectionDecoratorInterface
{
    public function __construct(
        private readonly SectionStyleRegistry $styleRegistry,
        private readonly int $defaultMaxWidth = 1320,
        private readonly string $defaultWidthMode = 'full',
    ) {
    }

    public function decorate(array $settings, Section $section): SectionDecoration
    {
        $classes = [];
        $styles = [];

        $custom = $settings['classes'] ?? '';
        if (\is_string($custom) && trim($custom) !== '') {
            foreach (preg_split('/\s+/', trim($custom)) ?: [] as $cls) {
                if ($cls !== '') {
                    $classes[] = $cls;
                }
            }
        }

        // A uniform section keeps its markup byte for byte. See
        // docs/internals/rendering.md#display-per-viewport
        $displays = SectionDisplay::resolve($settings);
        $uniform = SectionDisplay::isUniform($displays);
        if (!$uniform || $displays['desktop'] !== SectionDisplay::GRID) {
            $classes[] = 'cb-section--display-' . $displays['desktop'];
        }
        if (!$uniform) {
            $classes[] = 'cb-section--responsive';
            $classes[] = 'cb-section--t-' . $displays['tablet'];
            $classes[] = 'cb-section--m-' . $displays['mobile'];
        }
        $perRow = SectionDisplay::columnsPerRow($settings);
        foreach ($perRow as $viewport => $count) {
            $classes[] = 'cb-section--cols-' . $viewport[0];
            $styles['--cb-cols-' . $viewport[0]] = (string) $count;
        }
        // Reversing is for stacked columns, not for rows of several.
        if ($displays['mobile'] === SectionDisplay::GRID
            && ($perRow['mobile'] ?? 1) === 1
            && ($settings['reverseOnMobile'] ?? false) === true
        ) {
            $classes[] = 'cb-section--reverse-mobile';
        }
        if (\in_array(SectionDisplay::SLIDER, $displays, true)) {
            foreach (SectionDisplay::perView($settings) as $viewport => $count) {
                $styles['--cb-slides-' . $viewport[0]] = (string) $count;
            }
        }

        $widthMode = $settings['widthMode'] ?? $this->defaultWidthMode;
        if ($widthMode === 'centered') {
            $classes[] = 'cb-section--centered';
            // Missing key → fall back to the configured default. The
            // value 0 is preserved (user opting out of any cap).
            $maxWidth = \array_key_exists('maxWidth', $settings)
                ? $settings['maxWidth']
                : $this->defaultMaxWidth;
            if (\is_int($maxWidth) && $maxWidth > 0) {
                // Constrains the inner `.cb-row`, not the `<section>`, so the
                // background still spans the viewport. Read by layout.css.
                $styles['--cb-row-max-w'] = $maxWidth . 'px';
            }
        }

        $styleName = $settings['styleName'] ?? null;
        if (\is_string($styleName) && $styleName !== '') {
            $style = $this->styleRegistry->get($styleName);
            // Settings-only presets have no class to attach — their values
            // are merged into $settings upstream (BlockRenderer).
            if ($style !== null && $style->cssClass !== '') {
                $classes[] = $style->cssClass;
            }
        }

        $anchor = SectionAnchor::fromSettings($settings);
        if (\in_array(SectionDisplay::SLIDER, $displays, true) && ($settings[SectionDisplay::SLIDER_PEEK] ?? false) === true) {
            $classes[] = 'cb-section--slider-peek';
            $peek = SectionDisplay::peekSize($settings);
            if ($peek !== null) {
                $styles['--cb-slide-peek-size'] = $peek . '%';
            }
        }
        $classes = [...$classes, ...ViewportVisibility::classes(ViewportVisibility::ofSection($settings))];

        return new SectionDecoration(
            classes: $classes,
            attributes: $anchor !== null ? ['id' => $anchor] : [],
            inlineStyles: $styles,
        );
    }
}
