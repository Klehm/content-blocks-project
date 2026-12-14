<?php

declare(strict_types=1);

namespace ContentBlocks\Form\Type\Styling;

use ContentBlocks\Form\Type\ResponsiveType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * {@see ResponsiveBoxSpacingType} with one integer per viewport instead of a
 * four-side box. Used for the section gap.
 *
 * @see docs/internals/forms.md#the-responsive-styling-sub-types
 */
final class ResponsiveLengthType extends AbstractType
{
    public function getParent(): string
    {
        return ResponsiveType::class;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'entry_type' => IntegerType::class,
            'min' => 0,
            'placeholder' => '',
        ]);
        $resolver->setAllowedTypes('min', 'int');
        $resolver->setAllowedTypes('placeholder', 'string');
        $resolver->setNormalizer('entry_options', static fn (Options $options, array $value): array => $value + [
            'attr' => ['min' => $options['min'], 'placeholder' => $options['placeholder']],
        ]);
    }

    public function getBlockPrefix(): string
    {
        return 'cb_responsive_length';
    }
}
