<?php

declare(strict_types=1);

namespace ContentBlocks\Twig;

use ContentBlocks\Slider\BlockSlider;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * `cb_slider(options)`: what a block's carousel container carries, its
 * `data-cb-slider` config with the control labels translated.
 *
 * @see docs/guide/custom-blocks.md#a-carousel-inside-a-block
 */
final class SliderExtension extends AbstractExtension
{
    private const LABELS = [
        'carousel' => 'cb.slider.carousel',
        'slide' => 'cb.slider.slide',
        'previous' => 'cb.slider.previous',
        'next' => 'cb.slider.next',
        'goto' => 'cb.slider.goto',
    ];
    /** Only for a slider that moves on its own, or counts. */
    private const MOTION_LABELS = [
        'pause' => 'cb.slider.pause',
        'play' => 'cb.slider.play',
    ];
    private const COUNTER_LABELS = ['counter' => 'cb.slider.counter'];

    public function __construct(
        private readonly ?TranslatorInterface $translator = null,
    ) {
    }

    /**
     * @return list<TwigFunction>
     */
    public function getFunctions(): array
    {
        return [new TwigFunction('cb_slider', $this->slider(...))];
    }

    /**
     * @return array{class: string, style: string, config: string}
     */
    public function slider(mixed $options): array
    {
        $view = BlockSlider::view($options);
        $labels = [];
        $config = $view['config'];
        $ids = self::LABELS;
        if ($config['autoplay'] > 0 || ($config['continuous'] ?? 0) > 0) {
            $ids += self::MOTION_LABELS;
        }
        if (($config['indicator'] ?? null) === 'counter') {
            $ids += self::COUNTER_LABELS;
        }
        if ($this->translator !== null) {
            foreach ($ids as $key => $id) {
                $labels[$key] = $this->translator->trans($id, [], 'content_blocks');
            }
        }

        return [
            'class' => $view['class'],
            'style' => $view['style'],
            'config' => json_encode(
                $view['config'] + ($labels === [] ? [] : ['labels' => $labels]),
                \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE,
            ),
        ];
    }
}
