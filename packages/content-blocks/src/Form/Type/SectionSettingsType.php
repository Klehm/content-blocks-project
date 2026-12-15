<?php

declare(strict_types=1);

namespace ContentBlocks\Form\Type;

use ContentBlocks\Form\Extension\IconChoiceTypeExtension;
use ContentBlocks\Form\Type\Styling\ColumnStylesType;
use ContentBlocks\Form\Type\Styling\StylingType;
use ContentBlocks\Rendering\ViewportVisibility;
use ContentBlocks\Section\SectionAnchor;
use ContentBlocks\Section\SectionDisplay;
use ContentBlocks\Section\SectionStyleRegistry;
use ContentBlocks\Section\SectionTabs;
use ContentBlocks\Section\TabStyle;
use ContentBlocks\Section\TabStyleRegistry;
use ContentBlocks\Slider\SliderConfig;
use ContentBlocks\Slider\SliderFields;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Built-in form for the section settings sidebar, extended the standard
 * Symfony way. Extra fields land in `draft_settings` unchanged.
 *
 * @see docs/internals/forms.md#where-an-extension-lands-in-the-sidebar
 */
final class SectionSettingsType extends AbstractType
{
    /** `||` separates alternatives in cb-condition, `;` joins clauses. */
    private const ANY_SLIDER = 'display:slider||displayTablet:slider||displayMobile:slider';
    private const PEEKING = 'display:slider;sliderPeek:true'
        . '||displayTablet:slider;sliderPeek:true'
        . '||displayMobile:slider;sliderPeek:true';
    /** Autoplay steps; a continuous slider has no use for it. */
    private const STEPPING = 'display:slider;sliderContinuous:false'
        . '||displayTablet:slider;sliderContinuous:false'
        . '||displayMobile:slider;sliderContinuous:false';
    private const GLIDING = 'display:slider;sliderContinuous:true'
        . '||displayTablet:slider;sliderContinuous:true'
        . '||displayMobile:slider;sliderContinuous:true';
    private const WITH_DOTS = 'display:slider;sliderControls:both|dots'
        . '||displayTablet:slider;sliderControls:both|dots'
        . '||displayMobile:slider;sliderControls:both|dots';
    private const ANY_GRID = 'display:grid||displayTablet:grid||displayMobile:grid';
    private const ACCORDION_OWN = 'display:accordion'
        . '||display:grid|slider;displayTablet:accordion'
        . '||display:grid|slider;displayMobile:accordion';
    /** Stacked on a phone: a grid, with one column per row. */
    private const MOBILE_STACK = 'columnsPerRow.mobile:|1;displayMobile:grid'
        . '||columnsPerRow.mobile:|1;displayMobile:inherit;displayTablet:grid'
        . '||columnsPerRow.mobile:|1;displayMobile:inherit;displayTablet:inherit;display:grid';

    public const TAB_STRUCTURE = 'cb.section.settings.tab.structure';
    public const TAB_STYLING = 'cb.section.settings.tab.styling';
    public const TAB_COLUMN_STYLES = 'cb.section.settings.tab.column_styles';
    /** Not a section setting: each entry is written to its column. */
    public const COLUMN_STYLES = 'columnStyles';
    public const PANEL_LAYOUT = 'cb.section.settings.panel.layout';
    public const PANEL_WIDTH = 'cb.section.settings.panel.width';
    public const PANEL_ADVANCED = 'cb.section.settings.panel.advanced';
    public const PANEL_TAB = 'cb.section.settings.panel.tab';

    /**
     * A field and the ones it gates share a panel. Unlisted fields, a host's
     * among them, land on the first tab.
     */
    private const GROUPS = [
        'styleName' => self::TAB_STYLING,
        'stylingCustom' => self::TAB_STYLING,
        'styling' => self::TAB_STYLING,
        self::COLUMN_STYLES => self::TAB_COLUMN_STYLES,
    ];

    public const INDICATOR_CHOICES = [
        'cb.slider.options.indicator.dots' => 'dots',
        'cb.slider.options.indicator.counter' => 'counter',
        'cb.slider.options.indicator.progress' => 'progress',
    ];
    public const STEP_CHOICES = [
        'cb.slider.options.step.slide' => 'slide',
        'cb.slider.options.step.page' => 'page',
    ];
    public const DIRECTION_CHOICES = [
        'cb.slider.options.direction.forward' => 'forward',
        'cb.slider.options.direction.backward' => 'backward',
    ];

    private const PANELS = [
        'display' => self::PANEL_LAYOUT,
        SectionDisplay::SETTING_TABLET => self::PANEL_LAYOUT,
        SectionDisplay::SETTING_MOBILE => self::PANEL_LAYOUT,
        SectionDisplay::ACCORDION_SINGLE => self::PANEL_LAYOUT,
        SectionDisplay::ACCORDION_COLLAPSED => self::PANEL_LAYOUT,
        SectionDisplay::SLIDER_PER_VIEW => self::PANEL_LAYOUT,
        SectionDisplay::SLIDER_CONTROLS => self::PANEL_LAYOUT,
        SectionDisplay::SLIDER_AUTOPLAY => self::PANEL_LAYOUT,
        SectionDisplay::SLIDER_CONTINUOUS => self::PANEL_LAYOUT,
        SectionDisplay::SLIDER_SPEED => self::PANEL_LAYOUT,
        SectionDisplay::SLIDER_HOVER_SPEED => self::PANEL_LAYOUT,
        SectionDisplay::SLIDER_DIRECTION => self::PANEL_LAYOUT,
        SectionDisplay::SLIDER_HIDE_PAUSE => self::PANEL_LAYOUT,
        SectionDisplay::SLIDER_STEP => self::PANEL_LAYOUT,
        SectionDisplay::SLIDER_CENTER => self::PANEL_LAYOUT,
        SectionDisplay::SLIDER_DRAG => self::PANEL_LAYOUT,
        SectionDisplay::SLIDER_INDICATOR => self::PANEL_LAYOUT,
        SectionDisplay::SLIDER_LOOP => self::PANEL_LAYOUT,
        SectionDisplay::SLIDER_PEEK => self::PANEL_LAYOUT,
        SectionDisplay::SLIDER_PEEK_SIZE => self::PANEL_LAYOUT,
        SectionDisplay::COLUMNS_PER_ROW => self::PANEL_LAYOUT,
        'reverseOnMobile' => self::PANEL_LAYOUT,
        'columnWidths' => self::PANEL_LAYOUT,
        SectionTabs::SETTING => self::PANEL_TAB,
        SectionTabs::TITLE => self::PANEL_TAB,
        SectionTabs::SUBTITLE => self::PANEL_TAB,
        SectionTabs::ICON => self::PANEL_TAB,
        SectionTabs::NEW_GROUP => self::PANEL_TAB,
        SectionTabs::STYLE => self::PANEL_TAB,
        'widthMode' => self::PANEL_WIDTH,
        'maxWidth' => self::PANEL_WIDTH,
        SectionAnchor::SETTING => self::PANEL_ADVANCED,
        'classes' => self::PANEL_ADVANCED,
        ViewportVisibility::SETTING => self::PANEL_ADVANCED,
    ];

    private const WIDTH_ICONS = ['full' => 'width-full', 'centered' => 'width-centered'];

    private const DISPLAY_ICONS = [
        SectionDisplay::INHERIT => 'auto',
        SectionDisplay::GRID => 'display-grid',
        SectionDisplay::SLIDER => 'display-slider',
        SectionDisplay::TABS => 'display-tabs',
        SectionDisplay::ACCORDION => 'display-accordion',
    ];

    public function __construct(
        private readonly SectionStyleRegistry $styleRegistry,
        private readonly int $defaultMaxWidth = 1320,
        private readonly string $defaultWidthMode = 'full',
        private readonly ?TranslatorInterface $translator = null,
        private readonly TabStyleRegistry $tabStyles = new TabStyleRegistry(),
        /** @var array<array-key, mixed> */
        private readonly array $hiddenSliderOptions = [],
    ) {
    }

    /**
     * The `data-cb-condition` of a tab field shown for some styles only: a
     * host's own tab fields use it too.
     *
     * @param list<string> $styles
     */
    public static function tabStyleCondition(array $styles): string
    {
        return SectionTabs::SETTING . ':true;' . SectionTabs::STYLE . ':'
            . ($styles === [] ? '-' : implode('|', $styles));
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $widthMode = $options['data']['widthMode'] ?? $this->defaultWidthMode;
        // A tab past the first of its group: the style is the first's.
        $member = ($options['tab_group']['first'] ?? true) === false;
        $builder
            ->add('display', ChoiceType::class, [
                'required' => true,
                'expanded' => true,
                'choices' => [
                    'cb.section.settings.display.grid' => SectionDisplay::GRID,
                    'cb.section.settings.display.slider' => SectionDisplay::SLIDER,
                    'cb.section.settings.display.tabs' => SectionDisplay::TABS,
                    'cb.section.settings.display.accordion' => SectionDisplay::ACCORDION,
                ],
                'label' => 'cb.section.settings.display',
                'data' => SectionDisplay::fromSettings($options['data'] ?? []),
            ])
            // Tabs never appear below: from tabs, "inherit" is tabs.
            ->add(SectionDisplay::SETTING_TABLET, ChoiceType::class, self::belowOptions(
                $options['data'][SectionDisplay::SETTING_TABLET] ?? null,
            ))
            ->add(SectionDisplay::SETTING_MOBILE, ChoiceType::class, self::belowOptions(
                $options['data'][SectionDisplay::SETTING_MOBILE] ?? null,
            ))
            ->add(SectionDisplay::ACCORDION_SINGLE, CheckboxType::class, [
                'required' => false,
                'label' => 'cb.section.settings.accordion_single',
                'row_attr' => ['data-cb-condition' => self::ACCORDION_OWN],
            ])
            ->add(SectionDisplay::ACCORDION_COLLAPSED, CheckboxType::class, [
                'required' => false,
                'label' => 'cb.section.settings.accordion_collapsed',
                'row_attr' => ['data-cb-condition' => self::ACCORDION_OWN],
            ])
            ->add(SectionDisplay::SLIDER_PER_VIEW, SliderPerViewType::class, [
                'label' => 'cb.section.settings.slider_per_view',
                'row_attr' => ['data-cb-condition' => self::ANY_SLIDER],
            ])
            ->add(SectionDisplay::SLIDER_PEEK, CheckboxType::class, [
                'required' => false,
                'label' => 'cb.section.settings.slider_peek',
                'row_attr' => ['data-cb-condition' => self::ANY_SLIDER],
            ])
            ->add(SectionDisplay::SLIDER_PEEK_SIZE, IntegerType::class, [
                'required' => false,
                'label' => 'cb.section.settings.slider_peek_size',
                'attr' => [
                    'min' => SectionDisplay::MIN_PEEK,
                    'max' => SectionDisplay::MAX_PEEK,
                    'placeholder' => '12',
                ],
                'row_attr' => ['data-cb-condition' => self::PEEKING],
            ])
            ->add(SectionDisplay::SLIDER_CENTER, CheckboxType::class, [
                'required' => false,
                'label' => 'cb.slider.options.center',
                'help' => 'cb.slider.options.center_help',
                'row_attr' => ['data-cb-condition' => self::PEEKING],
            ])
            ->add(SectionDisplay::SLIDER_CONTROLS, ChoiceType::class, [
                'required' => true,
                'choices' => [
                    'cb.section.settings.slider_controls.both' => 'both',
                    'cb.section.settings.slider_controls.arrows' => 'arrows',
                    'cb.section.settings.slider_controls.dots' => 'dots',
                    'cb.section.settings.slider_controls.none' => 'none',
                ],
                'label' => 'cb.section.settings.slider_controls',
                'data' => SectionDisplay::sliderOptions($options['data'] ?? [])['controls'],
                'row_attr' => ['data-cb-condition' => self::ANY_SLIDER],
            ])
            ->add(SectionDisplay::SLIDER_INDICATOR, ChoiceType::class, [
                'required' => true,
                'choices' => self::INDICATOR_CHOICES,
                'choice_translation_domain' => 'content_blocks',
                'label' => 'cb.slider.options.indicator',
                'data' => SectionDisplay::sliderOptions($options['data'] ?? [])['indicator'] ?? 'dots',
                'row_attr' => ['data-cb-condition' => self::WITH_DOTS],
            ])
            ->add(SectionDisplay::SLIDER_STEP, ChoiceType::class, [
                'required' => true,
                'choices' => self::STEP_CHOICES,
                'choice_translation_domain' => 'content_blocks',
                'label' => 'cb.slider.options.step',
                'data' => SectionDisplay::sliderOptions($options['data'] ?? [])['step'] ?? 'slide',
                'row_attr' => ['data-cb-condition' => self::ANY_SLIDER],
            ])
            ->add(SectionDisplay::SLIDER_LOOP, CheckboxType::class, [
                'required' => false,
                'label' => 'cb.section.settings.slider_loop',
                'row_attr' => ['data-cb-condition' => self::ANY_SLIDER],
            ])
            ->add(SectionDisplay::SLIDER_DRAG, CheckboxType::class, [
                'required' => false,
                'label' => 'cb.slider.options.drag',
                'row_attr' => ['data-cb-condition' => self::ANY_SLIDER],
            ])
            ->add(SectionDisplay::SLIDER_CONTINUOUS, CheckboxType::class, [
                'required' => false,
                'label' => 'cb.section.settings.slider_continuous',
                'help' => 'cb.section.settings.slider_continuous_help',
                'row_attr' => ['data-cb-condition' => self::ANY_SLIDER],
            ])
            ->add(SectionDisplay::SLIDER_AUTOPLAY, IntegerType::class, [
                'required' => false,
                'label' => 'cb.section.settings.slider_autoplay',
                'help' => 'cb.section.settings.slider_autoplay_help',
                'attr' => ['min' => 0, 'max' => SectionDisplay::MAX_AUTOPLAY, 'placeholder' => '0'],
                'row_attr' => ['data-cb-condition' => self::STEPPING],
            ])
            ->add(SectionDisplay::SLIDER_SPEED, IntegerType::class, [
                'required' => false,
                'label' => 'cb.section.settings.slider_speed',
                'attr' => [
                    'min' => SectionDisplay::MIN_SPEED,
                    'max' => SectionDisplay::MAX_SPEED,
                    'placeholder' => (string) SectionDisplay::DEFAULT_SPEED,
                ],
                'row_attr' => ['data-cb-condition' => self::GLIDING],
            ])
            ->add(SectionDisplay::SLIDER_HOVER_SPEED, IntegerType::class, [
                'required' => false,
                'label' => 'cb.slider.options.hover_speed',
                'help' => 'cb.slider.options.hover_speed_help',
                'attr' => [
                    'min' => 0,
                    'max' => 100,
                    'placeholder' => (string) SliderConfig::DEFAULT_HOVER_SPEED,
                ],
                'row_attr' => ['data-cb-condition' => self::GLIDING],
            ])
            ->add(SectionDisplay::SLIDER_DIRECTION, ChoiceType::class, [
                'required' => true,
                'choices' => self::DIRECTION_CHOICES,
                'choice_translation_domain' => 'content_blocks',
                'label' => 'cb.slider.options.direction',
                'data' => SectionDisplay::sliderOptions($options['data'] ?? [])['direction'] ?? 'forward',
                'row_attr' => ['data-cb-condition' => self::GLIDING],
            ])
            ->add(SectionDisplay::SLIDER_HIDE_PAUSE, CheckboxType::class, [
                'required' => false,
                'label' => 'cb.slider.options.hide_pause',
                'help' => 'cb.slider.options.hide_pause_help',
                'row_attr' => ['data-cb-condition' => self::ANY_SLIDER],
            ])
            ->add(SectionTabs::SETTING, CheckboxType::class, [
                'required' => false,
                'label' => 'cb.section.settings.tab',
                'help' => $member ? 'cb.section.settings.tab_help_member' : 'cb.section.settings.tab_help',
            ])
            // The group's own: offered on its first tab, carried by the
            // others so the fields below follow it.
            ->add(SectionTabs::STYLE, $member ? HiddenType::class : ChoiceType::class, $member ? [
                'mapped' => false,
                'data' => $this->tabStyles->resolve($options['tab_group']['style'] ?? null)->name,
            ] : [
                'required' => true,
                'choices' => $this->tabStyles->choices(),
                'label' => 'cb.section.settings.tab_style',
                'help' => 'cb.section.settings.tab_style_help',
                'data' => $this->tabStyles->resolve(\is_string($options['data'][SectionTabs::STYLE] ?? null)
                    ? $options['data'][SectionTabs::STYLE]
                    : null)->name,
                'row_attr' => ['data-cb-condition' => 'tab:true'],
            ])
            ->add(SectionTabs::TITLE, TextType::class, [
                'required' => false,
                'label' => 'cb.section.settings.tab_title',
                'attr' => ['maxlength' => 120],
                'row_attr' => ['data-cb-condition' => 'tab:true'],
            ])
            ->add(SectionTabs::SUBTITLE, TextType::class, [
                'required' => false,
                'label' => 'cb.section.settings.tab_subtitle',
                'attr' => ['maxlength' => 160],
                'row_attr' => ['data-cb-condition' => self::tabStyleCondition(
                    $this->tabStyles->namesShowing(TabStyle::FIELD_SUBTITLE),
                )],
            ])
            ->add(SectionTabs::ICON, ImageUploadType::class, [
                'required' => false,
                'label' => 'cb.section.settings.tab_icon',
                'row_attr' => ['data-cb-condition' => self::tabStyleCondition(
                    $this->tabStyles->namesShowing(TabStyle::FIELD_ICON),
                )],
            ])
            ->add(SectionTabs::NEW_GROUP, CheckboxType::class, [
                'required' => false,
                'label' => 'cb.section.settings.tab_new_group',
                'help' => 'cb.section.settings.tab_new_group_help',
                'row_attr' => ['data-cb-condition' => 'tab:true'],
            ])
            ->add('widthMode', ChoiceType::class, [
                'required' => true,
                'expanded' => true,
                'choices' => [
                    'cb.section.settings.width.full' => 'full',
                    'cb.section.settings.width.centered' => 'centered',
                ],
                'label' => 'cb.section.settings.width',
                'data' => $widthMode,
            ])
            ->add('maxWidth', IntegerType::class, [
                'required' => false,
                'label' => 'cb.section.settings.max_width',
                // Only seen once the user clears the field, but kept in sync
                // with the configured default so the hint never lies.
                'attr' => ['placeholder' => (string) $this->defaultMaxWidth],
                // cb-section-settings-form keeps it in step with widthMode.
                'row_attr' => ['data-cb-section-settings-form-target' => 'maxWidthRow']
                    + ($widthMode === 'centered' ? [] : ['hidden' => 'hidden']),
            ])
            ->add(SectionAnchor::SETTING, TextType::class, [
                'required' => false,
                'label' => 'cb.section.settings.anchor',
                'help' => 'cb.section.settings.anchor_help',
                // No `pattern`: native validation would hold the autosave
                // before the server cleans a pasted `#` or a space.
                'attr' => [
                    'maxlength' => SectionAnchor::MAX_LENGTH,
                    'data-cb-section-settings-form-target' => 'anchorInput',
                    'data-action' => 'input->cb-section-settings-form#syncAnchorLink',
                ],
                // Adds the page link and its Copy button under the input.
                'block_prefix' => 'cb_section_anchor',
            ])
            ->add('classes', TextType::class, [
                'required' => false,
                'label' => 'cb.section.settings.classes',
                'help' => 'cb.section.settings.classes_help',
            ])
            ->add(ViewportVisibility::SETTING, ViewportVisibilityType::class, [
                'row_attr' => ['data-cb-condition' => 'tab:false'],
            ]);

        // A listener, not a constraint: a bare form factory has no validator.
        $anchor = $builder->get(SectionAnchor::SETTING);
        $anchor->addModelTransformer(new CallbackTransformer(
            static fn (mixed $value): mixed => $value,
            static fn (mixed $value): ?string => SectionAnchor::clean($value),
        ));
        $anchor->addEventListener(FormEvents::POST_SUBMIT, $this->validateAnchor(...));

        if ($options['column_count'] >= 2) {
            $builder->add(SectionDisplay::COLUMNS_PER_ROW, SliderPerViewType::class, [
                'label' => 'cb.section.settings.columns_per_row',
                'help' => 'cb.section.settings.columns_per_row_help',
                'desktop_placeholder' => '',
                'row_attr' => ['data-cb-condition' => self::ANY_GRID],
            ]);
            $builder->get(SectionDisplay::COLUMNS_PER_ROW)->addModelTransformer(new CallbackTransformer(
                SectionDisplay::columnsPerRowValue(...),
                static fn (mixed $value): mixed => $value,
            ));
            $builder->add('reverseOnMobile', CheckboxType::class, [
                'required' => false,
                'label' => 'cb.section.settings.reverse_on_mobile',
                'help' => 'cb.section.settings.reverse_on_mobile_help',
                'row_attr' => ['data-cb-condition' => self::MOBILE_STACK],
            ]);
        }

        // A CSV of percentages summing to 100 ("40,60"), kept canonical by
        // cb-section-settings-form. The visible inputs live in the template.
        if ($options['column_count'] >= 2) {
            $builder->add('columnWidths', HiddenType::class, [
                'required' => false,
                'label' => 'cb.section.settings.column_widths',
            ]);
        }

        $choices = $this->styleRegistry->getChoices();
        if (!empty($choices)) {
            $builder->add('styleName', ChoiceType::class, [
                'required' => false,
                'placeholder' => 'cb.section.settings.style.none',
                'choices' => $choices,
                'label' => 'cb.section.settings.style',
            ]);
        }

        // Hidden from the editor only: a stored value keeps rendering.
        $hidden = SliderFields::hidden($this->hiddenSliderOptions);
        foreach (SliderFields::SECTION as $name => $option) {
            if (\in_array($option, $hidden, true)) {
                $builder->remove($name);
            }
        }

        // Columns locked: the layout keeps its stored values, unmapped.
        if (!$options['include_layout']) {
            foreach (array_keys(self::PANELS, self::PANEL_LAYOUT, true) as $name) {
                $builder->remove((string) $name);
            }
        }

        // Unmapped, both keep their stored values, so the switch stays on.
        if (!$options['include_styling']) {
            return;
        }

        // Off drops the styling subtree on save, so switching presets never
        // fights stale field values. See forms.md.
        $builder->add('stylingCustom', CheckboxType::class, [
            'required' => false,
            'label' => 'cb.section.settings.styling_custom',
            'help' => 'cb.section.settings.styling_custom_help',
        ]);

        $builder->add('styling', StylingType::class, [
            'include_min_height' => true,
            'include_alignment' => true,
            'include_gap' => true,
            'include_background_image' => true,
            'row_attr' => ['data-cb-condition' => 'stylingCustom:true'],
        ]);

        // Saved with the section, then split per column by the controller.
        if ($options['include_layout'] && $options['column_styles'] !== []) {
            $builder->add(self::COLUMN_STYLES, ColumnStylesType::class, [
                'columns' => $options['column_styles'],
            ]);
        }
    }

    private function validateAnchor(FormEvent $event): void
    {
        $value = $event->getForm()->getData();
        if (\is_string($value) && !SectionAnchor::isValid($value)) {
            $key = 'cb.section.settings.anchor_invalid';
            $event->getForm()->addError(new FormError(
                $this->translator?->trans($key, [], 'content_blocks') ?? $key,
                $key,
            ));
        }
    }

    /**
     * `inherit` is dropped on save by {@see SectionDisplay::normalize()}.
     *
     * @return array<string, mixed>
     */
    private static function belowOptions(mixed $current): array
    {
        return [
            'required' => true,
            'expanded' => true,
            'data' => \in_array($current, SectionDisplay::ALL, true) ? $current : SectionDisplay::INHERIT,
            'choices' => [
                'cb.section.settings.display.inherit' => SectionDisplay::INHERIT,
                'cb.section.settings.display.grid' => SectionDisplay::GRID,
                'cb.section.settings.display.slider' => SectionDisplay::SLIDER,
                'cb.section.settings.display.accordion' => SectionDisplay::ACCORDION,
            ],
            'label' => false,
        ];
    }

    /**
     * Tabs, panels and icons as view vars rather than options, so a bare
     * form factory still builds this type. A value a host set is kept.
     */
    public function finishView(FormView $view, FormInterface $form, array $options): void
    {
        foreach ($view->children as $name => $child) {
            $child->vars['cb_group'] ??= self::GROUPS[$name] ?? self::TAB_STRUCTURE;
            if (isset(self::PANELS[$name])) {
                $child->vars['cb_panel'] ??= self::PANELS[$name];
            }
            $option = SliderFields::SECTION[$name] ?? null;
            if ($option !== null) {
                $child->vars['cb_fold'] ??= SliderFields::GROUPS[$option];
                if (isset(SliderFields::TOOLTIPS[$option])) {
                    $child->vars['cb_help_tooltip'] ??= SliderFields::TOOLTIPS[$option];
                }
            }
        }
        foreach (['display', SectionDisplay::SETTING_TABLET, SectionDisplay::SETTING_MOBILE] as $name) {
            if (isset($view->children[$name]) && ($view->children[$name]->vars['cb_icons'] ?? null) === null) {
                IconChoiceTypeExtension::decorate($view->children[$name], self::DISPLAY_ICONS, 'grid', 4, true);
            }
        }
        if (isset($view->children['widthMode']) && ($view->children['widthMode']->vars['cb_icons'] ?? null) === null) {
            IconChoiceTypeExtension::decorate(
                $view->children['widthMode'],
                self::WIDTH_ICONS,
                'row',
                null,
                true,
            );
        }
        if (isset($view->children['stylingCustom'])) {
            $view->children['stylingCustom']->vars['cb_help_tooltip']
                ??= 'cb.section.settings.styling_custom_tooltip';
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => null,
            'translation_domain' => 'content_blocks',
            // Drives whether the column-widths control is offered at all.
            'column_count' => 1,
            // The free styling fields and their switch; presets stay.
            'include_styling' => true,
            // Display, slider, accordion and column widths.
            'include_layout' => true,
            // The section's tab group: {first: bool, style: ?string}.
            'tab_group' => null,
            // The live columns, {id, label}, for the Columns style tab.
            'column_styles' => [],
        ]);
        $resolver->setAllowedTypes('column_styles', 'array');
        $resolver->setAllowedTypes('tab_group', ['null', 'array']);
        $resolver->setAllowedTypes('column_count', 'int');
        $resolver->setAllowedTypes('include_styling', 'bool');
        $resolver->setAllowedTypes('include_layout', 'bool');
    }
}
