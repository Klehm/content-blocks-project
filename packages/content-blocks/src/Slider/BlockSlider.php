<?php

declare(strict_types=1);

namespace ContentBlocks\Slider;

use ContentBlocks\Responsive\Responsive;
use ContentBlocks\Section\SectionDisplay;

/**
 * A block's slider, from what SliderOptionsType stores: the classes,
 * CSS variables and config its container carries for slider.js.
 *
 * @see docs/guide/custom-blocks.md#a-carousel-inside-a-block
 */
final class BlockSlider
{
    public const ENABLED = 'enabled';
    public const PER_VIEW = 'perView';
    public const PEEK = 'peek';
    public const CONTROLS = 'controls';
    public const AUTOPLAY = 'autoplay';
    public const LOOP = 'loop';
    public const CONTINUOUS = 'continuous';
    public const SPEED = 'speed';
    public const HOVER_SPEED = 'hoverSpeed';
    public const DIRECTION = 'direction';
    public const HIDE_PAUSE = 'hidePause';
    public const STEP = 'step';
    public const CENTER = 'center';
    public const DRAG = 'drag';
    public const INDICATOR = 'indicator';
    /** Space between slides in pixels, per viewport. */
    public const GAP = 'gap';
    public const MAX_GAP = 120;

    /** Share of the track the next slide shows, in percent. */
    public const MAX_PEEK = 60;

    private function __construct()
    {
    }

    /**
     * Read defensively: the options are stored block data of unknown age.
     *
     * @return array{
     *     class: string,
     *     style: string,
     *     config: array{
     *         controls: string,
     *         autoplay: int,
     *         loop: bool,
     *         continuous?: int,
     *         hoverSpeed?: int,
     *         direction?: string,
     *         pauseButton?: false,
     *         step?: string,
     *         drag?: true,
     *         indicator?: string,
     *     },
     * }
     */
    public static function view(mixed $options): array
    {
        $options = \is_array($options) ? $options : [];
        $config = SliderConfig::build([
            'controls' => $options[self::CONTROLS] ?? null,
            'autoplay' => $options[self::AUTOPLAY] ?? null,
            'loop' => $options[self::LOOP] ?? null,
            'continuous' => $options[self::CONTINUOUS] ?? null,
            'speed' => $options[self::SPEED] ?? null,
            'hoverSpeed' => $options[self::HOVER_SPEED] ?? null,
            'direction' => $options[self::DIRECTION] ?? null,
            'hidePause' => $options[self::HIDE_PAUSE] ?? null,
            'step' => $options[self::STEP] ?? null,
            'drag' => $options[self::DRAG] ?? null,
            'indicator' => $options[self::INDICATOR] ?? null,
        ]);
        $center = ($options[self::CENTER] ?? false) === true;

        return [
            'class' => 'cb-slider ' . Responsive::classes(
                'cb-slider',
                $options[self::ENABLED] ?? null,
                true,
            ) . ($center ? ' cb-slider--center' : ''),
            'style' => implode('; ', array_filter([
                Responsive::cssVariables('--cb-slides', Responsive::resolve(
                    $options[self::PER_VIEW] ?? null,
                    static fn (mixed $v): ?int => ($n = self::int($v)) !== null && $n >= 1
                        ? min($n, SectionDisplay::MAX_PER_VIEW) : null,
                    1,
                )),
                Responsive::cssVariables('--cb-slide-peek', Responsive::resolve(
                    $options[self::PEEK] ?? null,
                    static fn (mixed $v): ?int => ($n = self::int($v)) !== null && $n >= 0
                        ? min($n, self::MAX_PEEK) : null,
                    0,
                ), '%'),
                Responsive::cssVariables('--cb-slider-gap', Responsive::resolve(
                    $options[self::GAP] ?? null,
                    static fn (mixed $v): ?int => SliderConfig::clamp($v, 0, self::MAX_GAP),
                ), 'px'),
            ])),
            'config' => $config,
        ];
    }

    private static function int(mixed $value): ?int
    {
        if (\is_string($value) && ctype_digit($value)) {
            return (int) $value;
        }

        return \is_int($value) ? $value : null;
    }
}
