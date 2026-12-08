<?php

declare(strict_types=1);

namespace ContentBlocks\Form\Type;

use ContentBlocks\Form\Extension\IconChoiceTypeExtension;
use ContentBlocks\Rendering\ViewportVisibility;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * The "Hide on" field of a section or a block: one toggle per viewport.
 *
 * @internal
 *
 * @see docs/internals/rendering.md#visibility-per-viewport
 */
final class ViewportVisibilityType extends AbstractType
{
    private const ICONS = [
        'desktop' => 'viewport-desktop',
        'tablet' => 'viewport-tablet',
        'mobile' => 'viewport-mobile',
    ];

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        // Imported data never met the form: a malformed value must still open.
        $builder->addModelTransformer(new CallbackTransformer(
            ViewportVisibility::clean(...),
            ViewportVisibility::clean(...),
        ));
    }

    public function finishView(FormView $view, FormInterface $form, array $options): void
    {
        if (($view->vars['cb_icons'] ?? null) === null) {
            IconChoiceTypeExtension::decorate($view, self::ICONS, 'grid', 3, true);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'required' => false,
            'multiple' => true,
            'expanded' => true,
            'label' => 'cb.visibility.hidden_on',
            'help' => 'cb.visibility.hidden_on_help',
            'translation_domain' => 'content_blocks',
            'choice_translation_domain' => 'content_blocks',
            'choices' => [
                'cb.styling.viewport.desktop' => 'desktop',
                'cb.styling.viewport.tablet' => 'tablet',
                'cb.styling.viewport.mobile' => 'mobile',
            ],
        ]);
    }

    public function getParent(): string
    {
        return ChoiceType::class;
    }

    public function getBlockPrefix(): string
    {
        return 'cb_viewport_visibility';
    }
}
