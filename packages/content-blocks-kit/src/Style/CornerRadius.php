<?php

declare(strict_types=1);

namespace ContentBlocks\Kit\Style;

/**
 * The kit's `borderRadius`: four corners per viewport, in `border-radius`
 * order (top = top left). One set of corners is the shape stored before.
 *
 * @see docs/internals/kit.md#a-radius-per-viewport
 */
final class CornerRadius
{
    public const VIEWPORTS = ['desktop' => '', 'tablet' => '-t', 'mobile' => '-m'];
    private const CORNERS = ['top', 'right', 'bottom', 'left'];
    private const MAX = 200;

    /**
     * The stored value as `{desktop, tablet, mobile}`: an older single set of
     * corners becomes the desktop one.
     *
     * @return array<string, mixed>
     */
    public static function responsive(mixed $raw): array
    {
        if (!\is_array($raw) || $raw === []) {
            return [];
        }
        if (array_intersect_key($raw, self::VIEWPORTS) === []) {
            return ['desktop' => $raw];
        }

        return $raw;
    }

    /**
     * A `border-radius` per viewport suffix (`''`, `-t`, `-m`), an empty corner
     * inherited; an unset or repeated viewport is left out.
     *
     * @return array<string, string>
     */
    public static function values(mixed $raw): array
    {
        $raw = self::responsive($raw);
        $corners = [null, null, null, null];
        $out = [];
        $previous = null;
        foreach (self::VIEWPORTS as $viewport => $suffix) {
            $set = \is_array($raw[$viewport] ?? null) ? $raw[$viewport] : [];
            foreach (self::CORNERS as $i => $corner) {
                $px = self::px($set[$corner] ?? null);
                if ($px !== null) {
                    $corners[$i] = $px;
                }
            }
            if ($corners === [null, null, null, null]) {
                continue;
            }
            $value = implode(' ', array_map(static fn (?int $px): string => ($px ?? 0) . 'px', $corners));
            if ($value !== $previous) {
                $out[$suffix] = $value;
            }
            $previous = $value;
        }

        return $out;
    }

    private static function px(mixed $value): ?int
    {
        if (\is_string($value) && ctype_digit($value)) {
            $value = (int) $value;
        }
        if (\is_float($value) && is_finite($value) && floor($value) === $value) {
            $value = (int) $value;
        }

        return \is_int($value) && $value >= 0 ? min($value, self::MAX) : null;
    }
}
