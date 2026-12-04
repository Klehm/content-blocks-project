<?php

declare(strict_types=1);

namespace ContentBlocks\Section;

use ContentBlocks\Entity\Section;
use ContentBlocks\Image\ImageUrlResolverInterface;
use ContentBlocks\Image\PassthroughImageUrlResolver;
use ContentBlocks\Palette\ColorPaletteRegistry;
use ContentBlocks\Palette\CssColor;
use ContentBlocks\Rendering\ViewportVars;

/**
 * Reads the `styling` sub-form and emits the CSS custom properties and classes
 * that `styling.css` maps to real declarations, media queries included.
 *
 * @see docs/internals/rendering.md#section-decorators-emit-variables
 */
final class StylingSectionDecorator implements SectionDecoratorInterface
{
    /** Asked of the image resolver: a section spans the viewport. */
    private const BACKGROUND_WIDTH = 1920;
    private const ALIGN_MAP = [
        'start' => 'flex-start',
        'center' => 'center',
        'end' => 'flex-end',
    ];

    private readonly BackgroundImage $backgroundImage;

    public function __construct(
        ImageUrlResolverInterface $imageUrls = new PassthroughImageUrlResolver(),
        private readonly ColorPaletteRegistry $palette = new ColorPaletteRegistry(),
    ) {
        $this->backgroundImage = new BackgroundImage($imageUrls, $palette);
    }

    public function decorate(array $settings, Section $section): SectionDecoration
    {
        $styling = $settings['styling'] ?? null;
        if (!\is_array($styling) || $styling === []) {
            return new SectionDecoration();
        }

        $vars = [];
        $classes = [];
        $spaced = false;

        // Section vars are namespaced `--cb-s-*` so they do not inherit into
        // descendant blocks, which read `--cb-b-*`.
        foreach (['padding' => 's-pad', 'margin' => 's-mar'] as $key => $short) {
            $box = ViewportVars::box($styling[$key] ?? null, $short);
            if ($box !== null) {
                $spaced = true;
                $vars += $box;
            }
        }

        // Set on the section, inherited by the inner .cb-row.
        $vars += ViewportVars::single($styling['gap'] ?? null, 'gap');

        $bg = CssColor::safe($styling['backgroundColor'] ?? null);
        $tone = null;
        if ($bg !== null) {
            $vars['--cb-s-bg'] = $bg;
            $tone = $this->palette->tone($bg);
        }

        $image = $this->backgroundImage->vars($styling, 's', self::BACKGROUND_WIDTH);
        if ($image !== null) {
            $classes[] = 'cb-section--bg-image';
            $vars += $image['vars'];
            // The photo hides the colour: only a veil dense enough to carry
            // the text says whether it reads dark or light.
            $tone = $image['tone'];
        }

        if ($tone !== null) {
            $classes[] = 'cb-section--bg-' . $tone;
        }

        // Min height (value + unit).
        $minHeight = $styling['minHeight'] ?? null;
        if (\is_array($minHeight)) {
            $val = $minHeight['value'] ?? null;
            $unit = $minHeight['unit'] ?? 'px';
            if (\is_int($val) && $val > 0 && \in_array($unit, ['px', 'vh'], true)) {
                $vars['--cb-min-h'] = $val . $unit;
            }
        }

        // Vertical alignment (section is flex-column).
        $vAlign = $styling['verticalAlign'] ?? null;
        if (\is_string($vAlign) && isset(self::ALIGN_MAP[$vAlign])) {
            $vars['--cb-valign'] = self::ALIGN_MAP[$vAlign];
            $classes[] = 'cb-section--has-valign';
        }

        // An all-zero box emits nothing yet still needs the class that zeroes.
        if ($vars === [] && !$spaced) {
            return new SectionDecoration();
        }

        $classes[] = 'cb-section--styled';

        return new SectionDecoration(classes: $classes, inlineStyles: $vars);
    }
}
