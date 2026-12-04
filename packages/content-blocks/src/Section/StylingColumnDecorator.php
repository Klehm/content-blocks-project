<?php

declare(strict_types=1);

namespace ContentBlocks\Section;

use ContentBlocks\Form\Type\Styling\BoxSpacingType;
use ContentBlocks\Image\ImageUrlResolverInterface;
use ContentBlocks\Image\PassthroughImageUrlResolver;
use ContentBlocks\Palette\ColorPaletteRegistry;
use ContentBlocks\Palette\CssColor;
use ContentBlocks\Rendering\ViewportVars;

/**
 * A column's `styling` as `--cb-c-*` variables and classes. A decoration with
 * `cb-col--styled` is what makes the column render its `.cb-col__inner`.
 *
 * @internal
 *
 * @see docs/internals/rendering.md#column-styling
 */
final class StylingColumnDecorator
{
    public const STYLED = 'cb-col--styled';

    private const ALIGN_MAP = [
        'start' => 'flex-start',
        'center' => 'center',
        'end' => 'flex-end',
    ];
    /** Never under this: a column stacks to the full width on a phone. */
    private const MIN_IMAGE_WIDTH = 800;
    /** A full-width (`col-12`) column asks for what a section asks for. */
    private const IMAGE_WIDTH_PER_SPAN = 160;

    private readonly BackgroundImage $backgroundImage;

    public function __construct(
        ImageUrlResolverInterface $imageUrls = new PassthroughImageUrlResolver(),
        private readonly ColorPaletteRegistry $palette = new ColorPaletteRegistry(),
    ) {
        $this->backgroundImage = new BackgroundImage($imageUrls, $palette);
    }

    /** @param array<string, mixed> $styling */
    public function decorate(array $styling, string $preset): SectionDecoration
    {
        if ($styling === []) {
            return new SectionDecoration();
        }

        $vars = [];
        $classes = [];

        $box = ViewportVars::box($styling['padding'] ?? null, 'c-pad');
        $spaced = $box !== null;
        $vars += $box ?? [];

        $bg = CssColor::safe($styling['backgroundColor'] ?? null);
        $tone = null;
        if ($bg !== null) {
            $vars['--cb-c-bg'] = $bg;
            $tone = $this->palette->tone($bg);
        }

        $image = $this->backgroundImage->vars($styling, 'c', self::imageWidth($preset));
        if ($image !== null) {
            $classes[] = 'cb-col--bg-image';
            $vars += $image['vars'];
            $tone = $image['tone'];
        }
        if ($tone !== null) {
            $classes[] = 'cb-col--bg-' . $tone;
        }

        $vars += self::radius($styling['borderRadius'] ?? null);

        $align = $styling['verticalAlign'] ?? null;
        if (\is_string($align) && isset(self::ALIGN_MAP[$align])) {
            $vars['--cb-c-valign'] = self::ALIGN_MAP[$align];
        }

        // An all-zero padding is still a choice: it overrides a host's.
        if ($vars === [] && !$spaced) {
            return new SectionDecoration();
        }

        return new SectionDecoration(classes: [self::STYLED, ...$classes], inlineStyles: $vars);
    }

    /**
     * `--cb-c-radius(-t|-m)`, in corner order (top = top left). A corner a
     * viewport leaves empty inherits the wider one; a repeat is not emitted.
     *
     * @return array<string, string>
     */
    private static function radius(mixed $raw): array
    {
        if (!\is_array($raw)) {
            return [];
        }
        $px = [0, 0, 0, 0];
        $out = [];
        $previous = null;
        foreach (['desktop' => '', 'tablet' => '-t', 'mobile' => '-m'] as $viewport => $suffix) {
            $corners = \is_array($raw[$viewport] ?? null) ? $raw[$viewport] : [];
            foreach (['top', 'right', 'bottom', 'left'] as $i => $corner) {
                $v = $corners[$corner] ?? null;
                if (\is_int($v) && $v >= 0) {
                    $px[$i] = min($v, BoxSpacingType::MAX_RADIUS);
                }
            }
            $value = \count(array_unique($px)) === 1 ? $px[0] . 'px' : implode('px ', $px) . 'px';
            if ($value !== $previous) {
                $out['--cb-c-radius' . $suffix] = $value;
            }
            $previous = $value;
        }

        return $out === ['--cb-c-radius' => '0px'] ? [] : $out;
    }

    private static function imageWidth(string $preset): int
    {
        $span = preg_match('/^col-(\d+)$/', $preset, $m) === 1 ? min(12, (int) $m[1]) : 12;

        return max(self::MIN_IMAGE_WIDTH, $span * self::IMAGE_WIDTH_PER_SPAN);
    }
}
