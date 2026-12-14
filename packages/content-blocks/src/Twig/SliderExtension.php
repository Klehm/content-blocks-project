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
        if ($this->translator !== null) {
            foreach (self::LABELS as $key => $id) {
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
