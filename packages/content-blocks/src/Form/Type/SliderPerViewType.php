<?php

declare(strict_types=1);

namespace ContentBlocks\Form\Type;

use ContentBlocks\Section\SectionDisplay;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * One small number per viewport: the slides a slider shows at once, or the
 * columns a grid puts in a row.
 *
 * @see docs/internals/rendering.md#the-slider
 */
final class SliderPerViewType extends AbstractType
{
    public function getParent(): string
    {
        return ResponsiveType::class;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $attr = ['min' => 1, 'max' => SectionDisplay::MAX_PER_VIEW, 'placeholder' => ''];
        $resolver->setDefaults([
            'entry_type' => IntegerType::class,
            'entry_options' => ['attr' => $attr],
            'desktop_placeholder' => '1',
        ]);
        $resolver->setAllowedTypes('desktop_placeholder', 'string');
        $resolver->setNormalizer('viewport_options', static fn (Options $options, array $value): array => $value + [
            'desktop' => ['attr' => ['placeholder' => $options['desktop_placeholder']] + $attr],
        ]);
    }

    public function getBlockPrefix(): string
    {
        return 'cb_slider_per_view';
    }
}
