<?php

declare(strict_types=1);

namespace ContentBlocks\Section;

/**
 * The shape of a column's settings, kept in one place because they arrive
 * from untrusted payloads: a clipboard, an import file, a saved template.
 *
 * @see docs/internals/rendering.md#columns-and-tabs
 */
final class ColumnSettings
{
    public const LABEL = 'label';
    public const LABEL_MAX_LENGTH = 100;
    public const STYLING = 'styling';

    /** Styling key => the kind of value it holds. */
    public const STYLING_KEYS = [
        'padding' => 'box',
        'backgroundColor' => 'string',
        'backgroundImage' => 'string',
        'backgroundSize' => 'string',
        'backgroundPosition' => 'string',
        'overlayColor' => 'string',
        'overlayOpacity' => 'int',
        'borderRadius' => 'corners',
        'verticalAlign' => 'string',
    ];

    private const STRING_MAX_LENGTH = 2048;

    /**
     * Known keys only, well-formed values only. Empty leaves are dropped, so
     * `[]` means "nothing set".
     *
     * @return array<string, mixed>
     */
    public static function sanitize(mixed $raw): array
    {
        if (!\is_array($raw)) {
            return [];
        }

        $out = [];
        $label = $raw[self::LABEL] ?? null;
        if (\is_string($label)) {
            $label = trim(mb_substr($label, 0, self::LABEL_MAX_LENGTH));
            if ($label !== '') {
                $out[self::LABEL] = $label;
            }
        }

        $styling = self::sanitizeStyling($raw[self::STYLING] ?? null);
        if ($styling !== []) {
            $out[self::STYLING] = $styling;
        }

        return $out;
    }

    /**
     * The column's styling, sanitized; `[]` when it has none.
     *
     * @param array<string, mixed> $settings
     *
     * @return array<string, mixed>
     */
    public static function styling(array $settings): array
    {
        return self::sanitizeStyling($settings[self::STYLING] ?? null);
    }

    /** @return array<string, mixed> */
    private static function sanitizeStyling(mixed $raw): array
    {
        if (!\is_array($raw)) {
            return [];
        }

        $out = [];
        foreach (self::STYLING_KEYS as $key => $kind) {
            $value = $raw[$key] ?? null;
            $value = match ($kind) {
                'box' => self::box($value),
                'corners' => self::box(self::perViewport($value)),
                'int' => self::count($value),
                default => \is_string($value) && trim($value) !== ''
                    ? mb_substr(trim($value), 0, self::STRING_MAX_LENGTH)
                    : null,
            };
            if ($value !== null && $value !== []) {
                $out[$key] = $value;
            }
        }

        return $out;
    }

    /** A whole number ≥ 0; `40.0` too, how some JSON writers say 40. */
    private static function count(mixed $value): ?int
    {
        if (\is_float($value) && is_finite($value) && floor($value) === $value) {
            $value = (int) $value;
        }

        return \is_int($value) && $value >= 0 ? $value : null;
    }

    /**
     * `{desktop: {top: 10, …, linked: true}, tablet: …, mobile: …}`.
     *
     * @return array<string, array<string, int|bool>>
     */
    private static function box(mixed $raw): array
    {
        if (!\is_array($raw)) {
            return [];
        }
        $out = [];
        foreach (['desktop', 'tablet', 'mobile'] as $viewport) {
            $kept = self::sides($raw[$viewport] ?? null);
            if ($kept !== []) {
                $out[$viewport] = $kept;
            }
        }

        return $out;
    }

    /**
     * A radius first stored for every viewport at once (a number, then one
     * set of corners) reads as the desktop one.
     */
    private static function perViewport(mixed $raw): mixed
    {
        if (\is_int($raw) || \is_float($raw)) {
            return ['desktop' => $raw];
        }
        if (\is_array($raw) && array_intersect_key($raw, ['top' => 1, 'right' => 1, 'bottom' => 1, 'left' => 1]) !== []) {
            return ['desktop' => $raw];
        }

        return $raw;
    }

    /**
     * `{top: 10, …, linked: true}`; a bare number is the four of them, which
     * is how `borderRadius` was first stored.
     *
     * @return array<string, int|bool>
     */
    private static function sides(mixed $raw): array
    {
        $all = self::count($raw);
        if ($all !== null) {
            return ['top' => $all, 'right' => $all, 'bottom' => $all, 'left' => $all, 'linked' => true];
        }
        if (!\is_array($raw)) {
            return [];
        }
        $kept = [];
        foreach (['top', 'right', 'bottom', 'left'] as $side) {
            $px = self::count($raw[$side] ?? null);
            if ($px !== null) {
                $kept[$side] = $px;
            }
        }
        if ($kept !== [] && \is_bool($raw['linked'] ?? null)) {
            $kept['linked'] = $raw['linked'];
        }

        return $kept;
    }

    /**
     * The column's label, or null when it has none.
     *
     * @param array<string, mixed> $settings
     */
    public static function label(array $settings): ?string
    {
        $label = $settings[self::LABEL] ?? null;

        return \is_string($label) && trim($label) !== '' ? $label : null;
    }
}
