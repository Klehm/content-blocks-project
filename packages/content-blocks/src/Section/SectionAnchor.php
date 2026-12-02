<?php

declare(strict_types=1);

namespace ContentBlocks\Section;

/**
 * The `anchor` section setting: the section's `id`, so `#anchor` links to it.
 *
 * @see docs/internals/rendering.md#section-anchors
 */
final class SectionAnchor
{
    public const SETTING = 'anchor';

    public const MAX_LENGTH = 64;

    public const PATTERN = '[A-Za-z][A-Za-z0-9_\-]{0,63}';

    private function __construct()
    {
    }

    /** As stored: trimmed, no pasted leading `#`, spaces made dashes. */
    public static function clean(mixed $value): ?string
    {
        if (!\is_string($value)) {
            return null;
        }
        $value = (string) preg_replace('/\s+/u', '-', ltrim(trim($value), '#'));

        return $value === '' ? null : $value;
    }

    public static function isValid(string $anchor): bool
    {
        return preg_match('/^' . self::PATTERN . '$/D', $anchor) === 1;
    }

    /**
     * What a view may print, or null: settings can arrive unvalidated.
     *
     * @param array<string, mixed> $settings
     */
    public static function fromSettings(array $settings): ?string
    {
        $anchor = self::clean($settings[self::SETTING] ?? null);

        return $anchor !== null && self::isValid($anchor) ? $anchor : null;
    }
}
