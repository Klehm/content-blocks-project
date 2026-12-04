<?php

declare(strict_types=1);

namespace ContentBlocks\Section;

use ContentBlocks\Image\ImageUrlResolverInterface;
use ContentBlocks\Image\PassthroughImageUrlResolver;
use ContentBlocks\Palette\ColorPaletteRegistry;

/**
 * The background image of a section or a column as CSS variables: one place
 * to resolve, escape and whitelist what lands in `url("…")`.
 *
 * @internal
 *
 * @see docs/internals/rendering.md#column-styling
 */
final class BackgroundImage
{
    private const SIZES = ['cover' => true, 'contain' => true];
    private const POSITIONS = [
        'center' => true, 'top' => true, 'bottom' => true, 'left' => true, 'right' => true,
        'top left' => true, 'top right' => true, 'bottom left' => true, 'bottom right' => true,
    ];
    /** Veil opacity, in percent, from which it decides the tone class. */
    private const TONE_VEIL_OPACITY = 40;

    public function __construct(
        private readonly ImageUrlResolverInterface $imageUrls = new PassthroughImageUrlResolver(),
        private readonly ColorPaletteRegistry $palette = new ColorPaletteRegistry(),
    ) {
    }

    /**
     * Null when the styling holds no usable image. `tone` is the veil's, and
     * null under a veil too faint to carry the text.
     *
     * @param array<string, mixed> $styling
     * @param string               $prefix  `s` (section) or `c` (column)
     *
     * @return array{vars: array<string, string>, tone: ?string}|null
     */
    public function vars(array $styling, string $prefix, int $width): ?array
    {
        $image = $this->url($styling['backgroundImage'] ?? null, $width);
        if ($image === null) {
            return null;
        }

        $vars = ["--cb-{$prefix}-bg-img" => 'url("' . $image . '")'];
        $size = $styling['backgroundSize'] ?? null;
        if (\is_string($size) && isset(self::SIZES[$size])) {
            $vars["--cb-{$prefix}-bg-size"] = $size;
        }
        $position = $styling['backgroundPosition'] ?? null;
        if (\is_string($position) && isset(self::POSITIONS[$position])) {
            $vars["--cb-{$prefix}-bg-pos"] = $position;
        }
        $opacity = $styling['overlayOpacity'] ?? null;
        $opacity = \is_int($opacity) || (\is_string($opacity) && ctype_digit($opacity))
            ? min(100, (int) $opacity)
            : 0;
        $veil = $styling['overlayColor'] ?? null;
        $veil = \is_string($veil) && $this->palette->tone($veil) !== null ? $veil : '#000000';
        if ($opacity > 0) {
            $vars["--cb-{$prefix}-overlay"] = (string) ($opacity / 100);
            $vars["--cb-{$prefix}-overlay-color"] = $veil;
        }

        return [
            'vars' => $vars,
            'tone' => $opacity >= self::TONE_VEIL_OPACITY ? $this->palette->tone($veil) : null,
        ];
    }

    /**
     * Through the host's image resolver, then made safe inside `url("…")`:
     * a quote or a bracket in a stored path must not close the value.
     */
    private function url(mixed $src, int $width): ?string
    {
        if (!\is_string($src) || trim($src) === '' || preg_match('/[\x00-\x1f]/', $src) === 1) {
            return null;
        }
        $src = trim($src);
        // A scheme other than http(s) has no business in a stylesheet.
        if (preg_match('#^([a-z][a-z0-9+.-]*):#i', $src, $m) === 1 && !\in_array(strtolower($m[1]), ['http', 'https'], true)) {
            return null;
        }

        $url = $this->imageUrls->resolve($src, $width)->src;

        return strtr($url, ['"' => '%22', "'" => '%27', '(' => '%28', ')' => '%29', '\\' => '%5C', ' ' => '%20', ';' => '%3B']);
    }
}
