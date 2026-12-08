<?php

declare(strict_types=1);

namespace ContentBlocks\Rendering;

use ContentBlocks\Section\SectionTabs;

/**
 * The viewports a section or a block is hidden on, turned into `cb-hide-*`
 * classes. The content stays in the HTML.
 *
 * @see docs/internals/rendering.md#visibility-per-viewport
 */
final class ViewportVisibility
{
    /** Section setting. */
    public const SETTING = 'hiddenOn';
    /** Key in `Block.data`: reserved, so no block type can collide with it. */
    public const BLOCK_KEY = '_hiddenOn';
    public const VIEWPORTS = ['desktop', 'tablet', 'mobile'];

    /**
     * The known viewports of a stored value, in order, anything else dropped.
     *
     * @return list<string>
     */
    public static function clean(mixed $value): array
    {
        return \is_array($value)
            ? array_values(array_filter(self::VIEWPORTS, static fn (string $v): bool => \in_array($v, $value, true)))
            : [];
    }

    /**
     * A section shown as a tab is never hidden: its tab would stay.
     *
     * @param array<string, mixed> $settings
     *
     * @return list<string>
     */
    public static function ofSection(array $settings): array
    {
        return ($settings[SectionTabs::SETTING] ?? false) === true
            ? []
            : self::clean($settings[self::SETTING] ?? null);
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return list<string>
     */
    public static function ofBlock(array $data): array
    {
        return self::clean($data[self::BLOCK_KEY] ?? null);
    }

    /**
     * @param list<string> $viewports
     *
     * @return list<string>
     */
    public static function classes(array $viewports): array
    {
        return array_map(static fn (string $viewport): string => 'cb-hide-' . $viewport[0], $viewports);
    }
}
