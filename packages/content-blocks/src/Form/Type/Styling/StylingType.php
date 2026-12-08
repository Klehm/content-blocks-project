<?php

declare(strict_types=1);

namespace ContentBlocks\Form\Type\Styling;

use ContentBlocks\Form\Extension\IconChoiceTypeExtension;
use ContentBlocks\Form\Type\ImageUploadType;
use ContentBlocks\Form\Type\PaletteColorType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\RangeType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Every styling field, for sections and blocks alike — the irrelevant ones
 * gated by `include_*` options rather than by two near-identical types.
 *
 * @see docs/internals/forms.md#where-an-extension-lands-in-the-sidebar
 */
final class StylingType extends AbstractType
{
    public const PANEL_SPACING = 'cb.styling.panel.spacing';
    public const PANEL_BACKGROUND = 'cb.styling.panel.background';
    public const PANEL_LAYOUT = 'cb.styling.panel.layout';

    private const PANELS = [
        'padding' => self::PANEL_SPACING,
        'margin' => self::PANEL_SPACING,
        'gap' => self::PANEL_SPACING,
        'backgroundColor' => self::PANEL_BACKGROUND,
        'backgroundImage' => self::PANEL_BACKGROUND,
        'backgroundSize' => self::PANEL_BACKGROUND,
        'backgroundPosition' => self::PANEL_BACKGROUND,
        'overlayColor' => self::PANEL_BACKGROUND,
        'overlayOpacity' => self::PANEL_BACKGROUND,
        'borderRadius' => self::PANEL_BACKGROUND,
        'minHeight' => self::PANEL_LAYOUT,
        'maxWidth' => self::PANEL_LAYOUT,
        'verticalAlign' => self::PANEL_LAYOUT,
        'textAlign' => self::PANEL_LAYOUT,
        'textAlignTablet' => self::PANEL_LAYOUT,
        'textAlignMobile' => self::PANEL_LAYOUT,
        'alignSelf' => self::PANEL_LAYOUT,
    ];

    private const TEXT_ALIGN_LABELS = [
        'textAlign' => 'cb.styling.text_align',
        'textAlignTablet' => 'cb.styling.text_align_tablet',
        'textAlignMobile' => 'cb.styling.text_align_mobile',
    ];

    /** Field => arguments of {@see IconChoiceTypeExtension::decorate()}. */
    private const ICONS = [
        'verticalAlign' => [self::ALIGN_ICONS],
        'textAlign' => [self::HALIGN_ICONS],
        'textAlignTablet' => [self::HALIGN_ICONS],
        'textAlignMobile' => [self::HALIGN_ICONS],
        'alignSelf' => [self::HALIGN_ICONS],
        'backgroundSize' => [['' => 'fit-cover', 'contain' => 'fit-contain'], 'row', null, true],
        'backgroundPosition' => [self::POSITION_ICONS, 'grid', 3],
    ];

    private const ALIGN_ICONS = [
        '' => 'auto',
        'start' => 'valign-start',
        'center' => 'valign-center',
        'end' => 'valign-end',
    ];
    private const POSITION_ICONS = [
        'top left' => 'pos-tl',
        'top' => 'pos-tc',
        'top right' => 'pos-tr',
        'left' => 'pos-ml',
        '' => 'pos-mc',
        'right' => 'pos-mr',
        'bottom left' => 'pos-bl',
        'bottom' => 'pos-bc',
        'bottom right' => 'pos-br',
    ];
    private const HALIGN_ICONS = [
        '' => 'auto',
        'start' => 'halign-start',
        'center' => 'halign-center',
        'end' => 'halign-end',
        'justify' => 'halign-justify',
    ];

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('padding', ResponsiveBoxSpacingType::class, [
                'label' => 'cb.styling.padding',
                'allow_negative' => false,
            ]);
        // A column has none: it would fight the row's gap and spans.
        if ($options['include_margin']) {
            $builder->add('margin', ResponsiveBoxSpacingType::class, [
                'label' => 'cb.styling.margin',
                'allow_negative' => true,
            ]);
        }
        $builder
            // Its real empty state is what lets the styling defaults be
            // transparent instead of the old #ffffff hack.
            ->add('backgroundColor', PaletteColorType::class, [
                'required' => false,
                'label' => 'cb.styling.background_color',
            ]);

        if ($options['include_background_image']) {
            $this->addBackgroundImage($builder);
        }

        if ($options['include_border_radius']) {
            $builder->add('borderRadius', ResponsiveBoxSpacingType::class, [
                'required' => false,
                'label' => 'cb.styling.border_radius',
                'corners' => true,
            ]);
        }

        if ($options['include_gap']) {
            // Section-only: the gap between columns, responsive (D/T/M).
            // Falls back to the framework default (1rem) when unset.
            $builder->add('gap', ResponsiveLengthType::class, [
                'label' => 'cb.styling.gap',
                'placeholder' => '16',
            ]);
        }

        if ($options['include_min_height']) {
            $builder->add('minHeight', LengthType::class, [
                'required' => false,
                'label' => 'cb.styling.min_height',
                'units' => ['px', 'vh'],
                'default_unit' => 'px',
                'placeholder' => '0',
            ]);
        }

        if ($options['include_max_width']) {
            $builder->add('maxWidth', LengthType::class, [
                'required' => false,
                'label' => 'cb.styling.max_width',
                'units' => ['px'],
                'default_unit' => 'px',
                'placeholder' => '1200',
            ]);
        }

        if ($options['include_alignment']) {
            $builder->add('verticalAlign', ChoiceType::class, [
                'required' => false,
                'placeholder' => 'cb.styling.align.default',
                'expanded' => true,
                'label' => 'cb.styling.vertical_align',
                'choices' => [
                    'cb.styling.align.start' => 'start',
                    'cb.styling.align.center' => 'center',
                    'cb.styling.align.end' => 'end',
                ],
            ]);
        }

        if ($options['include_text_align']) {
            // One row with viewport tabs, see cb_text_align_row.
            foreach (self::TEXT_ALIGN_LABELS as $name => $label) {
                $builder->add($name, ChoiceType::class, [
                    'required' => false,
                    'placeholder' => $name === 'textAlign' ? 'cb.styling.align.default' : 'cb.styling.align.inherit',
                    'expanded' => true,
                    'label' => $label,
                    'choices' => [
                        'cb.styling.text_align.start' => 'start',
                        'cb.styling.text_align.center' => 'center',
                        'cb.styling.text_align.end' => 'end',
                        'cb.styling.text_align.justify' => 'justify',
                    ],
                ] + ($name === 'textAlign' ? ['block_prefix' => 'cb_text_align'] : []));
            }
        }

        if ($options['include_align_self']) {
            // Only meaningful once maxWidth is set, so cb-block-styling-form
            // keeps the row hidden until then.
            $builder->add('alignSelf', ChoiceType::class, [
                'required' => false,
                'placeholder' => 'cb.styling.align.default',
                'expanded' => true,
                'label' => 'cb.styling.horizontal_align',
                'choices' => [
                    'cb.styling.align.start' => 'start',
                    'cb.styling.align.center' => 'center',
                    'cb.styling.align.end' => 'end',
                ],
                'row_attr' => [
                    'data-cb-block-styling-form-target' => 'alignSelfRow',
                    'hidden' => 'hidden',
                ],
            ]);
        }
    }

    /** Section-only: the image, how it covers, and a veil for legible text. */
    private function addBackgroundImage(FormBuilderInterface $builder): void
    {
        $withImage = ['row_attr' => ['data-cb-condition' => 'backgroundImage']];
        $builder
            ->add('backgroundImage', ImageUploadType::class, [
                'required' => false,
                'label' => 'cb.styling.background_image',
            ])
            // The CSS default is the placeholder, so an untouched field
            // posts '' and stores nothing.
            ->add('backgroundSize', ChoiceType::class, [
                'required' => false,
                'label' => 'cb.styling.background_size',
                'placeholder' => 'cb.styling.background_size.cover',
                'choices' => [
                    'cb.styling.background_size.contain' => 'contain',
                ],
                'expanded' => true,
            ] + $withImage)
            // The grid reads left to right, top to bottom; the placeholder
            // is its centre cell.
            ->add('backgroundPosition', ChoiceType::class, [
                'required' => false,
                'label' => 'cb.styling.background_position',
                'placeholder' => 'cb.styling.background_position.center',
                'choices' => [
                    'cb.styling.background_position.top_left' => 'top left',
                    'cb.styling.background_position.top' => 'top',
                    'cb.styling.background_position.top_right' => 'top right',
                    'cb.styling.background_position.left' => 'left',
                    'cb.styling.background_position.right' => 'right',
                    'cb.styling.background_position.bottom_left' => 'bottom left',
                    'cb.styling.background_position.bottom' => 'bottom',
                    'cb.styling.background_position.bottom_right' => 'bottom right',
                ],
                'expanded' => true,
            ] + $withImage)
            ->add('overlayColor', PaletteColorType::class, [
                'required' => false,
                'label' => 'cb.styling.overlay_color',
            ] + $withImage)
            ->add('overlayOpacity', RangeType::class, [
                'required' => false,
                'label' => 'cb.styling.overlay_opacity',
                'attr' => ['min' => 0, 'max' => 90, 'step' => 5],
            ] + $withImage);

        // A range posts a string; the settings and the config hold an int.
        $builder->get('overlayOpacity')->addModelTransformer(new CallbackTransformer(
            static fn (mixed $value): string => (string) (\is_numeric($value) ? (int) $value : 0),
            static fn (mixed $value): ?int => \is_numeric($value) && (int) $value > 0 ? min(100, (int) $value) : null,
        ));
    }

    /**
     * Panels and icons as view vars rather than options, so a bare form
     * factory still builds this type. A value a host already set is kept.
     */
    public function finishView(FormView $view, FormInterface $form, array $options): void
    {
        foreach ($view->children as $name => $child) {
            if (isset(self::PANELS[$name])) {
                $child->vars['cb_panel'] ??= self::PANELS[$name];
            }
            if (isset(self::ICONS[$name]) && ($child->vars['cb_icons'] ?? null) === null) {
                IconChoiceTypeExtension::decorate($child, ...self::ICONS[$name]);
            }
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => null,
            'include_min_height' => false,
            'include_alignment' => false,
            'include_max_width' => false,
            'include_align_self' => false,
            'include_text_align' => false,
            'include_gap' => false,
            'include_background_image' => false,
            'include_margin' => true,
            'include_border_radius' => false,
            'translation_domain' => 'content_blocks',
            'label' => false,
        ]);
        $resolver->setAllowedTypes('include_min_height', 'bool');
        $resolver->setAllowedTypes('include_alignment', 'bool');
        $resolver->setAllowedTypes('include_max_width', 'bool');
        $resolver->setAllowedTypes('include_align_self', 'bool');
        $resolver->setAllowedTypes('include_gap', 'bool');
        $resolver->setAllowedTypes('include_text_align', 'bool');
        $resolver->setAllowedTypes('include_background_image', 'bool');
        $resolver->setAllowedTypes('include_margin', 'bool');
        $resolver->setAllowedTypes('include_border_radius', 'bool');
    }

    public function getBlockPrefix(): string
    {
        return 'cb_styling';
    }
}
