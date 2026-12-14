<?php

declare(strict_types=1);

namespace ContentBlocks\Section;

use ContentBlocks\Slider\SliderConfig;

/**
 * How a section shows its columns, per viewport: side by side, as a slider,
 * as tabs or as accordion panels. `display` is the desktop value.
 *
 * @see docs/internals/rendering.md#display-per-viewport
 */
final class SectionDisplay
{
    public const SETTING = 'display';
    public const SETTING_TABLET = 'displayTablet';
    public const SETTING_MOBILE = 'displayMobile';

    public const GRID = 'grid';
    public const SLIDER = 'slider';
    public const TABS = 'tabs';
    public const ACCORDION = 'accordion';
    /** The sidebar's "same as above" choice; never stored. */
    public const INHERIT = 'inherit';

    /** Accordion settings: one panel open at a time, and none at first. */
    public const ACCORDION_SINGLE = 'accordionSingle';
    public const ACCORDION_COLLAPSED = 'accordionCollapsed';

    /** Slider settings. */
    public const SLIDER_PER_VIEW = 'sliderPerView';
    public const SLIDER_CONTROLS = 'sliderControls';
    public const SLIDER_AUTOPLAY = 'sliderAutoplay';
    public const SLIDER_LOOP = 'sliderLoop';
    /** Shows a sliver of the next slide. */
    public const SLIDER_PEEK = 'sliderPeek';
    /** How much of it, in percent of the row; absent: the CSS default. */
    public const SLIDER_PEEK_SIZE = 'sliderPeekSize';
    public const MIN_PEEK = 5;
    public const MAX_PEEK = 45;
    public const CONTROLS = ['both', 'arrows', 'dots', 'none'];
    public const MAX_PER_VIEW = 6;
    public const MAX_AUTOPLAY = 60;
    /** Glides at a steady speed instead of stepping; replaces autoplay. */
    public const SLIDER_CONTINUOUS = 'sliderContinuous';
    /** Its speed, in pixels per second. */
    public const SLIDER_SPEED = 'sliderSpeed';
    public const MIN_SPEED = 5;
    public const MAX_SPEED = 400;
    public const DEFAULT_SPEED = 40;
    /** Percent of the speed kept on hover; 0 stops it. */
    public const SLIDER_HOVER_SPEED = 'sliderHoverSpeed';
    /** `forward` (default) or `backward`. */
    public const SLIDER_DIRECTION = 'sliderDirection';
    /** The pause button shows whenever the slider moves on its own. */
    public const SLIDER_HIDE_PAUSE = 'sliderHidePause';
    /** What an arrow moves: `slide` (default) or `page`. */
    public const SLIDER_STEP = 'sliderStep';
    /** The active slide in the middle, the glimpse split on both sides. */
    public const SLIDER_CENTER = 'sliderCenter';
    /** Dragging with a mouse, as a finger swipes. */
    public const SLIDER_DRAG = 'sliderDrag';
    /** `dots` (default), `counter` or `progress`. */
    public const SLIDER_INDICATOR = 'sliderIndicator';

    /** Grid setting: how many columns a row holds, per viewport. */
    public const COLUMNS_PER_ROW = 'columnsPerRow';

    public const VIEWPORTS = ['desktop', 'tablet', 'mobile'];

    /** The only values a render acts on; anything else reads as a grid. */
    public const ALL = [self::GRID, self::SLIDER, self::TABS, self::ACCORDION];

    /** What a narrower viewport may turn into, keyed by the one above. */
    private const COMPACTER = [
        self::GRID => [self::GRID, self::SLIDER, self::ACCORDION],
        self::SLIDER => [self::GRID, self::SLIDER, self::ACCORDION],
        self::TABS => [self::TABS, self::ACCORDION],
        self::ACCORDION => [self::ACCORDION],
    ];

    /** A tab of a section group, on a phone: the group is the accordion. */
    private const IN_TAB_GROUP_MOBILE = [
        self::GRID => [self::GRID, self::SLIDER],
        self::SLIDER => [self::GRID, self::SLIDER],
        self::TABS => [self::GRID],
        self::ACCORDION => [self::GRID],
    ];

    /**
     * The desktop value.
     *
     * @param array<string, mixed> $settings
     */
    public static function fromSettings(array $settings): string
    {
        $value = $settings[self::SETTING] ?? null;

        return \in_array($value, self::ALL, true) ? $value : self::GRID;
    }

    /**
     * Each viewport resolved: inherited when absent, and clamped to what the
     * viewport above allows.
     *
     * @param array<string, mixed> $settings
     *
     * @return array{desktop: string, tablet: string, mobile: string}
     */
    public static function resolve(array $settings): array
    {
        $desktop = self::fromSettings($settings);
        $tablet = self::below($desktop, $settings[self::SETTING_TABLET] ?? null);
        $mobile = $settings[self::SETTING_MOBILE] ?? null;

        return [
            'desktop' => $desktop,
            'tablet' => $tablet,
            'mobile' => ($settings[SectionTabs::SETTING] ?? false) === true
                ? self::belowInTabGroup($tablet, $mobile)
                : self::below($tablet, $mobile),
        ];
    }

    /**
     * @param bool $inTabGroup the mobile display of a section shown as a tab,
     *                         which may not nest tabs nor an accordion
     *
     * @return list<string>
     */
    public static function allowedBelow(string $above, bool $inTabGroup = false): array
    {
        $table = $inTabGroup ? self::IN_TAB_GROUP_MOBILE : self::COMPACTER;

        return $table[$above] ?? $table[self::GRID];
    }

    /**
     * Drops the tablet/mobile keys that resolve to the viewport above, so
     * what is stored is only what differs.
     *
     * @param array<string, mixed> $settings
     *
     * @return array<string, mixed>
     */
    public static function normalize(array $settings): array
    {
        $resolved = self::resolve($settings);
        foreach ([self::SETTING_TABLET => ['desktop', 'tablet'], self::SETTING_MOBILE => ['tablet', 'mobile']] as $key => [$above, $own]) {
            if ($resolved[$own] === $resolved[$above]) {
                unset($settings[$key]);
            } else {
                $settings[$key] = $resolved[$own];
            }
        }

        return $settings;
    }

    /**
     * @param array{desktop: string, tablet: string, mobile: string} $displays
     */
    public static function isUniform(array $displays): bool
    {
        return $displays['desktop'] === $displays['tablet'] && $displays['tablet'] === $displays['mobile'];
    }

    /** Whether the display prints the column labels as headings. */
    public static function showsTitles(string $display): bool
    {
        return $display === self::TABS || $display === self::ACCORDION;
    }

    /**
     * @param array<string, mixed> $settings
     *
     * @return array{single: bool, collapsed: bool}
     */
    public static function accordionOptions(array $settings): array
    {
        return [
            'single' => ($settings[self::ACCORDION_SINGLE] ?? false) === true,
            'collapsed' => ($settings[self::ACCORDION_COLLAPSED] ?? false) === true,
        ];
    }

    /**
     * Slides shown at once per viewport, inherited downwards, 1 by default.
     *
     * @param array<string, mixed> $settings
     *
     * @return array{desktop: int, tablet: int, mobile: int}
     */
    public static function perView(array $settings): array
    {
        $raw = $settings[self::SLIDER_PER_VIEW] ?? null;
        $raw = \is_array($raw) ? $raw : [];
        $out = [];
        $previous = 1;
        foreach (self::VIEWPORTS as $viewport) {
            $previous = self::count($raw[$viewport] ?? null) ?? $previous;
            $out[$viewport] = $previous;
        }

        return $out;
    }

    /**
     * Columns per row, where one is set and the columns are a plain grid. An
     * absent viewport keeps the width of its presets, it inherits nothing.
     *
     * @see docs/internals/rendering.md#columns-per-row
     *
     * @param array<string, mixed> $settings
     *
     * @return array<string, int> viewport => count
     */
    public static function columnsPerRow(array $settings): array
    {
        $raw = self::columnsPerRowValue($settings[self::COLUMNS_PER_ROW] ?? null);
        if ($raw === []) {
            return [];
        }
        $out = [];
        foreach (self::resolve($settings) as $viewport => $display) {
            // Tabs stacked on a phone keep a title above each column.
            if (self::showsTitles($display)) {
                break;
            }
            $count = self::count($raw[$viewport] ?? null);
            if ($display === self::GRID && $count !== null) {
                $out[$viewport] = $count;
            }
        }

        return $out;
    }

    /**
     * The stored value as a map: a plain number is the desktop one.
     *
     * @return array<string, mixed>
     */
    public static function columnsPerRowValue(mixed $value): array
    {
        return \is_array($value) ? $value : array_filter(['desktop' => self::count($value)]);
    }

    /**
     * The peek size in percent, or null for the CSS default.
     *
     * @param array<string, mixed> $settings
     */
    public static function peekSize(array $settings): ?int
    {
        $value = $settings[self::SLIDER_PEEK_SIZE] ?? null;
        if (\is_string($value) && ctype_digit($value)) {
            $value = (int) $value;
        }

        return \is_int($value) ? max(self::MIN_PEEK, min($value, self::MAX_PEEK)) : null;
    }

    /**
     * An option at its default is left out: a slider that sets none keeps
     * the config it had.
     *
     * @param array<string, mixed> $settings
     *
     * @return array{
     *     controls: string,
     *     autoplay: int,
     *     loop: bool,
     *     continuous?: int,
     *     hoverSpeed?: int,
     *     direction?: string,
     *     pauseButton?: false,
     *     step?: string,
     *     drag?: true,
     *     indicator?: string,
     * }
     */
    public static function sliderOptions(array $settings): array
    {
        return SliderConfig::build([
            'controls' => $settings[self::SLIDER_CONTROLS] ?? null,
            'autoplay' => $settings[self::SLIDER_AUTOPLAY] ?? null,
            'loop' => $settings[self::SLIDER_LOOP] ?? null,
            'continuous' => $settings[self::SLIDER_CONTINUOUS] ?? null,
            'speed' => $settings[self::SLIDER_SPEED] ?? null,
            'hoverSpeed' => $settings[self::SLIDER_HOVER_SPEED] ?? null,
            'direction' => $settings[self::SLIDER_DIRECTION] ?? null,
            'hidePause' => $settings[self::SLIDER_HIDE_PAUSE] ?? null,
            'step' => $settings[self::SLIDER_STEP] ?? null,
            'drag' => $settings[self::SLIDER_DRAG] ?? null,
            'indicator' => $settings[self::SLIDER_INDICATOR] ?? null,
        ]);
    }

    /**
     * Pixels per second, 0 when the switch is off; a missing or unreadable
     * speed is the default, an out-of-range one is brought in range.
     */
    public static function continuousSpeed(mixed $enabled, mixed $speed): int
    {
        if ($enabled !== true) {
            return 0;
        }
        if (\is_string($speed) && ctype_digit($speed)) {
            $speed = (int) $speed;
        }

        return \is_int($speed)
            ? max(self::MIN_SPEED, min($speed, self::MAX_SPEED))
            : self::DEFAULT_SPEED;
    }

    private static function count(mixed $value): ?int
    {
        if (\is_string($value) && ctype_digit($value)) {
            $value = (int) $value;
        }

        return \is_int($value) && $value >= 1 ? min($value, self::MAX_PER_VIEW) : null;
    }

    /** Stacked columns when the viewport above has panels of its own. */
    private static function belowInTabGroup(string $above, mixed $value): string
    {
        $allowed = self::allowedBelow($above, true);
        if (\is_string($value) && \in_array($value, $allowed, true)) {
            return $value;
        }

        return \in_array($above, $allowed, true) ? $above : self::GRID;
    }

    private static function below(string $above, mixed $value): string
    {
        return \is_string($value) && \in_array($value, self::allowedBelow($above), true)
            ? $value
            : $above;
    }
}
