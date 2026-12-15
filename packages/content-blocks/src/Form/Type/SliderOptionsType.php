<?php

declare(strict_types=1);

namespace ContentBlocks\Form\Type;

use ContentBlocks\Section\SectionDisplay;
use ContentBlocks\Slider\BlockSlider;
use ContentBlocks\Slider\SliderConfig;
use ContentBlocks\Slider\SliderFields;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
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
        BlockSlider::CONTINUOUS => false,
        BlockSlider::SPEED => SectionDisplay::DEFAULT_SPEED,
        BlockSlider::HOVER_SPEED => SliderConfig::DEFAULT_HOVER_SPEED,
        BlockSlider::DIRECTION => 'forward',
        BlockSlider::HIDE_PAUSE => false,
        BlockSlider::STEP => 'slide',
        BlockSlider::CENTER => false,
        BlockSlider::DRAG => false,
        BlockSlider::INDICATOR => 'dots',
        BlockSlider::GAP => ['desktop' => null, 'tablet' => null, 'mobile' => null],
    ];

    /** @param array<array-key, mixed> $hiddenSliderOptions */
    public function __construct(private readonly array $hiddenSliderOptions = [])
    {
    }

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
            ->add(BlockSlider::GAP, ResponsiveType::class, $domain + [
                'label' => 'cb.slider.options.gap',
                'entry_type' => IntegerType::class,
                'entry_options' => ['attr' => [
                    'min' => 0,
                    'max' => BlockSlider::MAX_GAP,
                    'placeholder' => '16',
                ]],
            ])
            ->add(BlockSlider::PEEK, ResponsiveType::class, $domain + [
                'label' => 'cb.slider.options.peek',
                'help' => 'cb.slider.options.peek_help',
                'entry_type' => IntegerType::class,
                'entry_options' => ['attr' => ['min' => 0, 'max' => BlockSlider::MAX_PEEK]],
            ])
            ->add(BlockSlider::CENTER, CheckboxType::class, $domain + [
                'required' => false,
                'label' => 'cb.slider.options.center',
                'help' => 'cb.slider.options.center_help',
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
            ->add(BlockSlider::INDICATOR, ChoiceType::class, $domain + [
                'label' => 'cb.slider.options.indicator',
                'choices' => SectionSettingsType::INDICATOR_CHOICES,
                'choice_translation_domain' => 'content_blocks',
                'row_attr' => ['data-cb-condition' => BlockSlider::CONTROLS . ':both|dots'],
            ])
            ->add(BlockSlider::STEP, ChoiceType::class, $domain + [
                'label' => 'cb.slider.options.step',
                'choices' => SectionSettingsType::STEP_CHOICES,
                'choice_translation_domain' => 'content_blocks',
            ])
            ->add(BlockSlider::LOOP, CheckboxType::class, $domain + [
                'required' => false,
                'label' => 'cb.section.settings.slider_loop',
            ])
            ->add(BlockSlider::DRAG, CheckboxType::class, $domain + [
                'required' => false,
                'label' => 'cb.slider.options.drag',
            ])
            ->add(BlockSlider::CONTINUOUS, CheckboxType::class, $domain + [
                'required' => false,
                'label' => 'cb.section.settings.slider_continuous',
                'help' => 'cb.section.settings.slider_continuous_help',
            ])
            ->add(BlockSlider::AUTOPLAY, IntegerType::class, $domain + [
                'required' => false,
                'label' => 'cb.section.settings.slider_autoplay',
                'help' => 'cb.section.settings.slider_autoplay_help',
                'attr' => ['min' => 0, 'max' => SectionDisplay::MAX_AUTOPLAY, 'placeholder' => '0'],
                'row_attr' => ['data-cb-condition' => BlockSlider::CONTINUOUS . ':false'],
            ])
            ->add(BlockSlider::SPEED, IntegerType::class, $domain + [
                'required' => false,
                'label' => 'cb.section.settings.slider_speed',
                'attr' => [
                    'min' => SectionDisplay::MIN_SPEED,
                    'max' => SectionDisplay::MAX_SPEED,
                    'placeholder' => (string) SectionDisplay::DEFAULT_SPEED,
                ],
                'row_attr' => ['data-cb-condition' => BlockSlider::CONTINUOUS . ':true'],
            ])
            ->add(BlockSlider::HOVER_SPEED, IntegerType::class, $domain + [
                'required' => false,
                'label' => 'cb.slider.options.hover_speed',
                'help' => 'cb.slider.options.hover_speed_help',
                'attr' => [
                    'min' => 0,
                    'max' => 100,
                    'placeholder' => (string) SliderConfig::DEFAULT_HOVER_SPEED,
                ],
                'row_attr' => ['data-cb-condition' => BlockSlider::CONTINUOUS . ':true'],
            ])
            ->add(BlockSlider::DIRECTION, ChoiceType::class, $domain + [
                'label' => 'cb.slider.options.direction',
                'choices' => SectionSettingsType::DIRECTION_CHOICES,
                'choice_translation_domain' => 'content_blocks',
                'row_attr' => ['data-cb-condition' => BlockSlider::CONTINUOUS . ':true'],
            ])
            ->add(BlockSlider::HIDE_PAUSE, CheckboxType::class, $domain + [
                'required' => false,
                'label' => 'cb.slider.options.hide_pause',
                'help' => 'cb.slider.options.hide_pause_help',
            ]);

        // Hidden from the editor only: a stored value keeps rendering.
        foreach (SliderFields::hidden([...$this->hiddenSliderOptions, ...$options['hidden_options']]) as $name) {
            $builder->remove($name);
        }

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
            // Its own scope: a block field named `continuous` stays out of it.
            'attr' => ['data-controller' => 'cb-condition'],
            // Options this block leaves out, on top of the host's.
            'hidden_options' => [],
        ]);
        $resolver->setAllowedTypes('hidden_options', 'array');
    }

    /** Groups and tooltips as view vars: a bare factory still builds it. */
    public function finishView(FormView $view, FormInterface $form, array $options): void
    {
        foreach ($view->children as $name => $child) {
            if (isset(SliderFields::GROUPS[$name])) {
                $child->vars['cb_fold'] ??= SliderFields::GROUPS[$name];
            }
            if (isset(SliderFields::TOOLTIPS[$name])) {
                $child->vars['cb_help_tooltip'] ??= SliderFields::TOOLTIPS[$name];
            }
        }
    }

    public function getBlockPrefix(): string
    {
        return 'cb_slider_options';
    }
}
