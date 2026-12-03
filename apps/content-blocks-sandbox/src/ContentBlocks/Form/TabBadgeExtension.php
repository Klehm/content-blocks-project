<?php

declare(strict_types=1);

namespace App\ContentBlocks\Form;

use ContentBlocks\Form\Type\SectionSettingsType;
use Symfony\Component\Form\AbstractTypeExtension;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;

/**
 * Reference example: a host's own tab field, in the core's Tab panel, shown
 * only for the `steps` style that draws it (config/packages/content_blocks.yaml).
 *
 * Its value lands in the section's settings; the style's template reads it
 * as `tab.settings.tabBadge`.
 */
final class TabBadgeExtension extends AbstractTypeExtension
{
    public static function getExtendedTypes(): iterable
    {
        return [SectionSettingsType::class];
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('tabBadge', TextType::class, [
            'label' => 'app.tab_badge',
            'translation_domain' => 'messages',
            'required' => false,
            'attr' => ['maxlength' => 20, 'placeholder' => 'app.tab_badge_placeholder'],
            'cb_panel' => SectionSettingsType::PANEL_TAB,
            'row_attr' => ['data-cb-condition' => SectionSettingsType::tabStyleCondition(['steps'])],
        ]);
    }
}
