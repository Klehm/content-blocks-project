<?php

declare(strict_types=1);

namespace ContentBlocks\I18n\Tests\Field;

use ContentBlocks\BlockType\AbstractBlockType;
use ContentBlocks\BlockType\BlockTypeRegistry;
use ContentBlocks\Form\Type\LinkType;
use ContentBlocks\I18n\Field\FieldMetadataReader;
use ContentBlocks\I18n\Tests\Fixtures\CatalogFactory;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\UrlType;
use Symfony\Component\Form\FormBuilderInterface;

/**
 * A type built on a known one reads as it, a rich text stays html, and the
 * core's LinkType is a widget of its own: shared until a language changes it.
 */
final class FieldMetadataWidgetTest extends TestCase
{
    public function testATypeBuiltOnAKnownOneReadsAsIt(): void
    {
        $registry = new BlockTypeRegistry();
        $registry->register(new WidgetFixtureBlock());
        $reader = new FieldMetadataReader($registry, CatalogFactory::formFactory());

        $widgets = array_map(
            static fn (array $m): string => $m['widget'],
            array_intersect_key($reader->forBlockType('widgets'), array_flip(['link', 'ownLink', 'url', 'body', 'rich'])),
        );

        $this->assertSame([
            'link' => 'link',
            'ownLink' => 'link',
            'url' => 'url',
            'body' => 'textarea',
            'rich' => 'html',
        ], $widgets);
    }
}

final class WidgetFixtureBlock extends AbstractBlockType
{
    public function getType(): string
    {
        return 'widgets';
    }

    public function getLabel(): string
    {
        return 'Widgets';
    }

    public function buildForm(FormBuilderInterface $builder, array $data): void
    {
        $builder
            ->add('link', LinkType::class, ['cb_translatable' => true])
            ->add('ownLink', FixtureOwnLinkType::class, ['cb_translatable' => true])
            ->add('url', UrlType::class, ['cb_translatable' => true])
            ->add('body', TextareaType::class, ['cb_translatable' => true])
            ->add('rich', FixtureRichTextType::class, ['cb_translatable' => true]);
    }

    public function getDefaultData(): array
    {
        return ['link' => '', 'ownLink' => '', 'url' => '', 'body' => '', 'rich' => ''];
    }
}

final class FixtureRichTextType extends AbstractType
{
    public function getParent(): string
    {
        return TextareaType::class;
    }

    public function getBlockPrefix(): string
    {
        return 'fixture_rich_text';
    }
}

final class FixtureOwnLinkType extends AbstractType
{
    public function getParent(): string
    {
        return LinkType::class;
    }
}
