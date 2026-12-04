<?php

declare(strict_types=1);

namespace ContentBlocks\Form\Type\Styling;

use ContentBlocks\Section\ColumnSettings;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * The styling of each column of a section, one `c{id}` child per column, for
 * the section sidebar's Columns style tab.
 *
 * @see docs/internals/rendering.md#column-styling
 */
final class ColumnStylesType extends AbstractType
{
    public const PREFIX = 'c';

    /** One column's styling fields; the content schema maps the same ones. */
    public const STYLING_OPTIONS = [
        'include_margin' => false,
        'include_background_image' => true,
        'include_border_radius' => true,
        'include_alignment' => true,
    ];

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        foreach ($options['columns'] as $column) {
            $builder->add(self::PREFIX . $column['id'], StylingType::class, self::STYLING_OPTIONS);
            self::keepColumnFields($builder->get(self::PREFIX . $column['id']));
        }
    }

    /**
     * Drops what a host's StylingType extension added: a column keeps only
     * the keys of {@see ColumnSettings::STYLING_KEYS}, so it would be lost.
     */
    public static function keepColumnFields(FormBuilderInterface $styling): void
    {
        foreach (array_keys($styling->all()) as $name) {
            if (!isset(ColumnSettings::STYLING_KEYS[$name])) {
                $styling->remove((string) $name);
            }
        }
    }

    /** Panel titles: the column's label, else its position. */
    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $titles = [];
        foreach ($options['columns'] as $i => $column) {
            $titles[self::PREFIX . $column['id']] = [
                'label' => $column['label'] ?? null,
                'n' => $i + 1,
            ];
        }
        $view->vars['cb_column_titles'] = $titles;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => null,
            // list<array{id: int, label: ?string}>, in draft order.
            'columns' => [],
            'label' => false,
            'required' => false,
            'translation_domain' => 'content_blocks',
        ]);
        $resolver->setAllowedTypes('columns', 'array');
    }

    public function getBlockPrefix(): string
    {
        return 'cb_column_styles';
    }
}
