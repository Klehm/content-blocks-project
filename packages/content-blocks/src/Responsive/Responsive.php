<?php

declare(strict_types=1);

namespace ContentBlocks\Responsive;

/**
 * Reads a setting stored per viewport (`{desktop, tablet, mobile}`), or a
 * plain value written before the setting had viewports.
 *
 * @see docs/guide/responsive-settings.md
 */
final class Responsive
{
    public const VIEWPORTS = ['desktop', 'tablet', 'mobile'];

    /** The short name each viewport takes in a CSS variable or class. */
    public const SUFFIXES = ['desktop' => 'd', 'tablet' => 't', 'mobile' => 'm'];

    private function __construct()
    {
    }

    /**
     * The three values, a blank one filled from the viewport above when
     * `$inherit`, else left null. A plain value is the desktop's.
     *
     * @param (callable(mixed): mixed)|null $normalize null for a value to drop
     *
     * @return array{desktop: mixed, tablet: mixed, mobile: mixed}
     */
    public static function resolve(
        mixed $value,
        ?callable $normalize = null,
        mixed $default = null,
        bool $inherit = true,
    ): array {
        $raw = self::split($value);
        $out = [];
        $above = $default;
        foreach (self::VIEWPORTS as $viewport) {
            $one = $raw[$viewport] ?? null;
            if ($one === '' || $one === []) {
                $one = null;
            }
            if ($one !== null && $normalize !== null) {
                $one = $normalize($one);
            }
            if ($one === null) {
                $one = $viewport === 'desktop' || $inherit ? $above : null;
            }
            $out[$viewport] = $one;
            if ($inherit && $one !== null) {
                $above = $one;
            }
        }

        return $out;
    }

    /**
     * What a form or a store sees: the three keys, a plain value as the
     * desktop's, anything else dropped.
     *
     * @return array{desktop: mixed, tablet: mixed, mobile: mixed}
     */
    public static function split(mixed $value): array
    {
        if (!\is_array($value)) {
            $value = $value === null ? [] : ['desktop' => $value];
        }
        $out = [];
        foreach (self::VIEWPORTS as $viewport) {
            $out[$viewport] = $value[$viewport] ?? null;
        }

        return $out;
    }

    /** Whether any viewport holds a value. */
    public static function isEmpty(mixed $value): bool
    {
        foreach (self::split($value) as $one) {
            if ($one !== null && $one !== '' && $one !== []) {
                return false;
            }
        }

        return true;
    }

    /**
     * `--name-d: v; --name-t: v; --name-m: v`, inheritance resolved, so the
     * CSS reads one variable per range. A value CSS could break on is left out.
     */
    public static function cssVariables(string $name, mixed $value, string $unit = '', mixed $default = null): string
    {
        if (preg_match('/^--[a-z0-9][a-z0-9-]*$/i', $name) !== 1 || preg_match('/^[a-z%]*$/i', $unit) !== 1) {
            return '';
        }
        $out = [];
        foreach (self::resolve($value, self::cssValue(...), self::cssValue($default)) as $viewport => $one) {
            if ($one !== null) {
                $out[] = sprintf('%s-%s: %s%s', $name, self::SUFFIXES[$viewport], $one, is_numeric($one) ? $unit : '');
            }
        }

        return implode('; ', $out);
    }

    /**
     * `prefix-d-v prefix-t-v prefix-m-v`, inheritance resolved, so the CSS
     * writes one rule per range. `true`/`false` read `on`/`off`.
     */
    public static function classes(string $prefix, mixed $value, mixed $default = null): string
    {
        if (preg_match('/^[a-z][a-z0-9_-]*$/i', $prefix) !== 1) {
            return '';
        }
        $out = [];
        foreach (self::resolve($value, self::token(...), self::token($default)) as $viewport => $one) {
            if ($one !== null) {
                $out[] = sprintf('%s-%s-%s', $prefix, self::SUFFIXES[$viewport], $one);
            }
        }

        return implode(' ', $out);
    }

    private static function cssValue(mixed $value): ?string
    {
        if (\is_int($value) || \is_float($value)) {
            return (string) $value;
        }
        if (\is_string($value) && preg_match('/^-?[a-z0-9.%#_-]+$/i', $value) === 1) {
            return $value;
        }

        return null;
    }

    private static function token(mixed $value): ?string
    {
        if (\is_bool($value)) {
            return $value ? 'on' : 'off';
        }
        if (\is_int($value) || (\is_string($value) && preg_match('/^[a-z0-9_-]+$/i', $value) === 1)) {
            return strtolower((string) $value);
        }

        return null;
    }
}
