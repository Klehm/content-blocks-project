<?php

declare(strict_types=1);

namespace ContentBlocks\Form\Type;

use ContentBlocks\Responsive\Responsive;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Any field, once per viewport, under the sidebar's D/T/M switcher; stored
 * as `{desktop, tablet, mobile}`, read back with {@see Responsive::resolve()}.
 *
 * @see docs/guide/responsive-settings.md
 */
final class ResponsiveType extends AbstractType
{
    public function __construct(
        private readonly ?TranslatorInterface $translator = null,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        foreach (Responsive::VIEWPORTS as $viewport) {
            $type = $options['entry_type'];
            $entry = ['required' => false]
                + ($options['viewport_options'][$viewport] ?? [])
                + $options['entry_options']
                + ['label' => 'cb.styling.viewport.' . $viewport, 'translation_domain' => 'content_blocks'];
            $below = $viewport !== 'desktop' && $options['inherit'];
            if ($below && is_a($type, CheckboxType::class, true)) {
                // A box cannot say "as above": a three-way select instead.
                [$type, $entry] = [ChoiceType::class, $this->triState($entry)];
            } elseif ($below && is_a($type, ChoiceType::class, true)) {
                $entry += ['placeholder' => $this->trans('cb.responsive.inherit')];
            }
            $builder->add($viewport, $type, $entry);
        }

        // A plain value stored before the setting had viewports is desktop's.
        $builder->addModelTransformer(new CallbackTransformer(
            static fn (mixed $value): array => Responsive::split($value),
            static fn (mixed $value): array => Responsive::split($value),
        ));
    }

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $view->vars['cb_inherit'] = $options['inherit'];
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired('entry_type');
        $resolver->setDefaults([
            'data_class' => null,
            'required' => false,
            'entry_options' => [],
            'viewport_options' => [],
            'inherit' => true,
            'translation_domain' => 'content_blocks',
        ]);
        $resolver->setAllowedTypes('entry_type', 'string');
        $resolver->setAllowedTypes('entry_options', 'array');
        $resolver->setAllowedTypes('viewport_options', 'array');
        $resolver->setAllowedTypes('inherit', 'bool');
    }

    public function getBlockPrefix(): string
    {
        return 'cb_responsive';
    }

    /**
     * @param array<string, mixed> $entry
     *
     * @return array<string, mixed>
     */
    private function triState(array $entry): array
    {
        unset($entry['false_values'], $entry['value']);

        return [
            'choices' => [$this->trans('cb.responsive.yes') => true, $this->trans('cb.responsive.no') => false],
            'choice_translation_domain' => false,
            'placeholder' => $this->trans('cb.responsive.inherit'),
        ] + $entry;
    }

    /** Here, not in the theme: the entry's own domain would miss the key. */
    private function trans(string $key): string
    {
        return $this->translator?->trans($key, [], 'content_blocks') ?? $key;
    }
}
