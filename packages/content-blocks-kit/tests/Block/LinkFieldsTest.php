<?php

declare(strict_types=1);

namespace ContentBlocks\Kit\Tests\Block;

use ContentBlocks\Form\Type\LinkType;
use ContentBlocks\Kit\Block\ButtonBlock;
use ContentBlocks\Kit\Block\ImageBlock;
use ContentBlocks\Kit\Form\Type\BreadcrumbItemType;
use ContentBlocks\Kit\Form\Type\ButtonGroupItemType;
use ContentBlocks\Kit\Form\Type\CardItemType;
use ContentBlocks\Kit\Form\Type\GalleryItemType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\Forms;
use Symfony\Component\Validator\Validation;

/**
 * Every kit field that points at a page takes a reference, not only a URL.
 */
final class LinkFieldsTest extends TestCase
{
    public function testTheButtonAndImageLinksAreLinkFields(): void
    {
        foreach ([new ButtonBlock(), new ImageBlock()] as $block) {
            $builder = $this->factory()->createBuilder(FormType::class, $block->getDefaultData());
            $block->buildForm($builder, $block->getDefaultData());

            $this->assertInstanceOf(LinkType::class, $builder->get('url')->getType()->getInnerType(), $block->getType());
            $this->assertTrue($builder->get('url')->getOption('cb_translatable'));
        }
    }

    /** @return iterable<string, array{class-string}> */
    public static function itemTypes(): iterable
    {
        yield 'button group' => [ButtonGroupItemType::class];
        yield 'card' => [CardItemType::class];
        yield 'gallery' => [GalleryItemType::class];
        yield 'breadcrumb' => [BreadcrumbItemType::class];
    }

    /** @param class-string $type */
    #[DataProvider('itemTypes')]
    public function testCollectionEntryLinksAreLinkFields(string $type): void
    {
        $form = $this->factory()->create($type);

        $this->assertInstanceOf(LinkType::class, $form->get('url')->getConfig()->getType()->getInnerType());
    }

    private function factory(): FormFactoryInterface
    {
        return Forms::createFormFactoryBuilder()
            ->addExtension(new ValidatorExtension(Validation::createValidator()))
            ->addTypeExtension(new \ContentBlocks\Form\Extension\TranslatableFieldTypeExtension())
            ->addTypeExtension(new \ContentBlocks\Form\Extension\SidebarLayoutTypeExtension())
            ->getFormFactory();
    }
}
