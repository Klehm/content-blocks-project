<?php

declare(strict_types=1);

namespace ContentBlocks\Section;

/**
 * The width rule of a section: centered or not, and the cap of its row.
 *
 * @see docs/internals/rendering.md#section-tabs
 *
 * @internal
 */
final class SectionWidth
{
    /**
     * @param array<string, mixed> $settings
     */
    public static function isCentered(array $settings, string $defaultWidthMode = 'full'): bool
    {
        return ($settings['widthMode'] ?? $defaultWidthMode) === 'centered';
    }

    /**
     * The row's cap in pixels; null when there is none. A missing `maxWidth`
     * falls back on the default, 0 means no cap.
     *
     * @param array<string, mixed> $settings
     */
    public static function maxWidth(array $settings, int $defaultMaxWidth = 1320, string $defaultWidthMode = 'full'): ?int
    {
        if (!self::isCentered($settings, $defaultWidthMode)) {
            return null;
        }
        $maxWidth = \array_key_exists('maxWidth', $settings) ? $settings['maxWidth'] : $defaultMaxWidth;

        return \is_int($maxWidth) && $maxWidth > 0 ? $maxWidth : null;
    }
}
