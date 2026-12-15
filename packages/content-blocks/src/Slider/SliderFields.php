<?php

declare(strict_types=1);

namespace ContentBlocks\Slider;

use ContentBlocks\Section\SectionDisplay;

/**
 * How the slider options are laid out in a sidebar, for a section and a
 * block alike: their group, and the ones a host may hide.
 *
 * @see docs/internals/forms.md#slider-options-in-groups
 */
final class SliderFields
{
    public const GROUP_SLIDES = 'cb.slider.group.slides';
    public const GROUP_NAVIGATION = 'cb.slider.group.navigation';
    public const GROUP_MOTION = 'cb.slider.group.motion';

    /** Option => group, each group in the order its fields are drawn. */
    public const GROUPS = [
        BlockSlider::PER_VIEW => self::GROUP_SLIDES,
        BlockSlider::GAP => self::GROUP_SLIDES,
        BlockSlider::PEEK => self::GROUP_SLIDES,
        BlockSlider::CENTER => self::GROUP_SLIDES,
        BlockSlider::CONTROLS => self::GROUP_NAVIGATION,
        BlockSlider::INDICATOR => self::GROUP_NAVIGATION,
        BlockSlider::STEP => self::GROUP_NAVIGATION,
        BlockSlider::LOOP => self::GROUP_NAVIGATION,
        BlockSlider::DRAG => self::GROUP_NAVIGATION,
        BlockSlider::CONTINUOUS => self::GROUP_MOTION,
        BlockSlider::AUTOPLAY => self::GROUP_MOTION,
        BlockSlider::SPEED => self::GROUP_MOTION,
        BlockSlider::HOVER_SPEED => self::GROUP_MOTION,
        BlockSlider::DIRECTION => self::GROUP_MOTION,
        BlockSlider::HIDE_PAUSE => self::GROUP_MOTION,
    ];

    /** What `content_blocks.slider.hidden_options` accepts. */
    public const HIDEABLE = [
        BlockSlider::GAP,
        BlockSlider::PEEK,
        BlockSlider::CENTER,
        BlockSlider::CONTROLS,
        BlockSlider::INDICATOR,
        BlockSlider::STEP,
        BlockSlider::LOOP,
        BlockSlider::DRAG,
        BlockSlider::CONTINUOUS,
        BlockSlider::AUTOPLAY,
        BlockSlider::SPEED,
        BlockSlider::HOVER_SPEED,
        BlockSlider::DIRECTION,
        BlockSlider::HIDE_PAUSE,
    ];

    /** Section setting => the option it is the section's spelling of. */
    public const SECTION = [
        SectionDisplay::SLIDER_PER_VIEW => BlockSlider::PER_VIEW,
        SectionDisplay::SLIDER_PEEK => BlockSlider::PEEK,
        SectionDisplay::SLIDER_PEEK_SIZE => BlockSlider::PEEK,
        SectionDisplay::SLIDER_CENTER => BlockSlider::CENTER,
        SectionDisplay::SLIDER_CONTROLS => BlockSlider::CONTROLS,
        SectionDisplay::SLIDER_INDICATOR => BlockSlider::INDICATOR,
        SectionDisplay::SLIDER_STEP => BlockSlider::STEP,
        SectionDisplay::SLIDER_LOOP => BlockSlider::LOOP,
        SectionDisplay::SLIDER_DRAG => BlockSlider::DRAG,
        SectionDisplay::SLIDER_CONTINUOUS => BlockSlider::CONTINUOUS,
        SectionDisplay::SLIDER_AUTOPLAY => BlockSlider::AUTOPLAY,
        SectionDisplay::SLIDER_SPEED => BlockSlider::SPEED,
        SectionDisplay::SLIDER_HOVER_SPEED => BlockSlider::HOVER_SPEED,
        SectionDisplay::SLIDER_DIRECTION => BlockSlider::DIRECTION,
        SectionDisplay::SLIDER_HIDE_PAUSE => BlockSlider::HIDE_PAUSE,
    ];

    /** Option => the long help, behind an (i) after the short one. */
    public const TOOLTIPS = [
        BlockSlider::PEEK => 'cb.slider.options.peek_tooltip',
        BlockSlider::CONTINUOUS => 'cb.slider.options.continuous_tooltip',
        BlockSlider::AUTOPLAY => 'cb.slider.options.autoplay_tooltip',
        BlockSlider::HOVER_SPEED => 'cb.slider.options.hover_speed_tooltip',
        BlockSlider::HIDE_PAUSE => 'cb.slider.options.hide_pause_tooltip',
    ];

    /** An option with no meaning once the one it hangs on is hidden. */
    private const FOLLOWERS = [
        BlockSlider::PEEK => [BlockSlider::CENTER],
        BlockSlider::CONTINUOUS => [
            BlockSlider::SPEED,
            BlockSlider::HOVER_SPEED,
            BlockSlider::DIRECTION,
        ],
    ];

    private function __construct()
    {
    }

    /**
     * The options to leave out of a form; unknown names are ignored.
     *
     * @param array<array-key, mixed> $names
     *
     * @return list<string>
     */
    public static function hidden(array $names): array
    {
        $hidden = [];
        foreach ($names as $name) {
            if (!\is_string($name) || !\in_array($name, self::HIDEABLE, true)) {
                continue;
            }
            $hidden[$name] = true;
            foreach (self::FOLLOWERS[$name] ?? [] as $follower) {
                $hidden[$follower] = true;
            }
        }

        return array_keys($hidden);
    }
}
