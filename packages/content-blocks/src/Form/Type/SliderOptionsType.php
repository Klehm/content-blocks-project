<?php

declare(strict_types=1);

namespace ContentBlocks\Form\Type;

use ContentBlocks\Section\SectionDisplay;
use ContentBlocks\Slider\BlockSlider;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * The settings of a carousel inside a block, as a section slider's; no
 * constraints (bare factory), BlockSlider brings a stored value in range.
 *
 * @see docs/guide/custom-blocks.md#a-carousel-inside-a-block
 */
final class SliderOptionsType extends AbstractType
{
    /** What a block without stored options starts from. */
    public const DEFAULTS = [
        BlockSlider::ENABLED => ['desktop' => true, 'tablet' => null, 'mobile' => null],
        BlockSlider::PER_VIEW => ['desktop' => 1, 'tablet' => null, 'mobile' => null],
        BlockSlider::PEEK => ['desktop' => 0, 'tablet' => null, 'mobile' => null],
        BlockSlider::CONTROLS => 'both',
        BlockSlider::AUTOPLAY => 0,
        BlockSlider::LOOP => false,
    ];

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $domain = ['translation_domain' => 'content_blocks'];
        $builder
            ->add(BlockSlider::ENABLED, ResponsiveType::class, $domain + [
                'label' => 'cb.slider.options.enabled',
                'entry_type' => CheckboxType::class,
            ])
            ->add(BlockSlider::PER_VIEW, SliderPerViewType::class, $domain + [
                'label' => 'cb.section.settings.slider_per_view',
            ])
            ->add(BlockSlider::PEEK, ResponsiveType::class, $domain + [
                'label' => 'cb.slider.options.peek',
                'help' => 'cb.slider.options.peek_help',
                'entry_type' => IntegerType::class,
                'entry_options' => ['attr' => ['min' => 0, 'max' => BlockSlider::MAX_PEEK]],
            ])
            ->add(BlockSlider::CONTROLS, ChoiceType::class, $domain + [
                'label' => 'cb.section.settings.slider_controls',
                'choices' => [
                    'cb.section.settings.slider_controls.both' => 'both',
                    'cb.section.settings.slider_controls.arrows' => 'arrows',
                    'cb.section.settings.slider_controls.dots' => 'dots',
                    'cb.section.settings.slider_controls.none' => 'none',
                ],
                'choice_translation_domain' => 'content_blocks',
            ])
            ->add(BlockSlider::AUTOPLAY, IntegerType::class, $domain + [
                'required' => false,
                'label' => 'cb.section.settings.slider_autoplay',
                'help' => 'cb.section.settings.slider_autoplay_help',
                'attr' => ['min' => 0, 'max' => SectionDisplay::MAX_AUTOPLAY, 'placeholder' => '0'],
            ])
            ->add(BlockSlider::LOOP, CheckboxType::class, $domain + [
                'required' => false,
                'label' => 'cb.section.settings.slider_loop',
            ]);

        // Missing keys read as the defaults, or the switch would save "off".
        $builder->addModelTransformer(new CallbackTransformer(
            static fn (mixed $value): array => (\is_array($value) ? $value : []) + self::DEFAULTS,
            static fn (mixed $value): mixed => $value,
        ));
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => null,
            'required' => false,
            'translation_domain' => 'content_blocks',
        ]);
    }

    public function getBlockPrefix(): string
    {
        return 'cb_slider_options';
    }
}
