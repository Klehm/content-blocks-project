<?php

declare(strict_types=1);

namespace ContentBlocks\Kit\Tests\Block;

use ContentBlocks\Form\Extension\TranslatableFieldTypeExtension;
use ContentBlocks\Kit\Block\ImageBlock;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\Forms;
use Symfony\Component\Validator\Validation;

final class ImageFormConditionsTest extends TestCase
{
    // A full image takes a fixed height (a banner); the width stays custom.
    public function testTheFixedHeightIsOfferedOnAFullImageToo(): void
    {
        $factory = Forms::createFormFactoryBuilder()
            ->addExtension(new ValidatorExtension(Validation::createValidator()))
            ->addTypeExtension(new TranslatableFieldTypeExtension())
            ->addTypeExtension(new \ContentBlocks\Form\Extension\SidebarLayoutTypeExtension())
            ->getFormFactory();
        $block = new ImageBlock();
        $builder = $factory->createBuilder(FormType::class, null, ['data_class' => null]);
        $block->buildForm($builder, $block->getDefaultData());
        $condition = static fn (string $field): ?string
            => $builder->get($field)->getOption('row_attr')['data-cb-condition'] ?? null;

        $this->assertSame('size:custom', $condition('customWidth'));
        $this->assertSame('size:full|custom', $condition('customHeightAuto'));
        foreach (['customHeight', 'customHeightTablet', 'customHeightMobile'] as $field) {
            $this->assertSame('size:full|custom;customHeightAuto:false', $condition($field), $field);
        }
    }
}
