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
     *     config: array{controls: string, autoplay: int, loop: bool},
     * }
     */
    public static function view(mixed $options): array
    {
        $options = \is_array($options) ? $options : [];
        $controls = $options[self::CONTROLS] ?? null;
        $autoplay = self::int($options[self::AUTOPLAY] ?? 0) ?? 0;

        return [
            'class' => 'cb-slider ' . Responsive::classes(
                'cb-slider',
                $options[self::ENABLED] ?? null,
                true,
            ),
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
            ])),
            'config' => [
                'controls' => \in_array($controls, SectionDisplay::CONTROLS, true) ? $controls : 'both',
                'autoplay' => max(0, min($autoplay, SectionDisplay::MAX_AUTOPLAY)),
                'loop' => ($options[self::LOOP] ?? false) === true,
            ],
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
