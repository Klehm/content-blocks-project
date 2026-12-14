<?php

declare(strict_types=1);

namespace ContentBlocks\Slider;

use ContentBlocks\Section\SectionDisplay;

/**
 * The `data-cb-slider` config slider.js reads, built the same way for a
 * section and a block; an option left at its default is left out.
 *
 * @see docs/internals/rendering.md#the-slider
 */
final class SliderConfig
{
    public const STEPS = ['slide', 'page'];
    public const DIRECTIONS = ['forward', 'backward'];
    public const INDICATORS = ['dots', 'counter', 'progress'];
    /** Share of the speed kept under the pointer, in percent. */
    public const DEFAULT_HOVER_SPEED = 25;

    private function __construct()
    {
    }

    /**
     * Read defensively: stored data of unknown age.
     *
     * @param array{
     *     controls?: mixed,
     *     autoplay?: mixed,
     *     loop?: mixed,
     *     continuous?: mixed,
     *     speed?: mixed,
     *     hoverSpeed?: mixed,
     *     direction?: mixed,
     *     hidePause?: mixed,
     *     step?: mixed,
     *     drag?: mixed,
     *     indicator?: mixed,
     * } $raw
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
    public static function build(array $raw): array
    {
        $controls = $raw['controls'] ?? null;
        $config = [
            'controls' => \in_array($controls, SectionDisplay::CONTROLS, true) ? $controls : 'both',
            'autoplay' => self::clamp($raw['autoplay'] ?? null, 0, SectionDisplay::MAX_AUTOPLAY) ?? 0,
            'loop' => ($raw['loop'] ?? false) === true,
        ];
        $speed = SectionDisplay::continuousSpeed($raw['continuous'] ?? false, $raw['speed'] ?? null);
        if ($speed > 0) {
            $config['continuous'] = $speed;
            $hover = self::clamp($raw['hoverSpeed'] ?? null, 0, 100);
            if ($hover !== null && $hover !== self::DEFAULT_HOVER_SPEED) {
                $config['hoverSpeed'] = $hover;
            }
            if (($raw['direction'] ?? null) === 'backward') {
                $config['direction'] = 'backward';
            }
        }
        if (($raw['hidePause'] ?? false) === true) {
            $config['pauseButton'] = false;
        }
        if (($raw['step'] ?? null) === 'page') {
            $config['step'] = 'page';
        }
        if (($raw['drag'] ?? false) === true) {
            $config['drag'] = true;
        }
        $indicator = $raw['indicator'] ?? null;
        if ($indicator === 'counter' || $indicator === 'progress') {
            $config['indicator'] = $indicator;
        }

        return $config;
    }

    /** An int or a digit string brought in range; anything else is null. */
    public static function clamp(mixed $value, int $min, int $max): ?int
    {
        if (\is_string($value) && preg_match('/^-?\d+$/', $value) === 1) {
            $value = (int) $value;
        }

        return \is_int($value) ? max($min, min($value, $max)) : null;
    }
}
