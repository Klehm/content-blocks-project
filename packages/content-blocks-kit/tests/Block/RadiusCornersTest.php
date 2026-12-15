<?php

declare(strict_types=1);

namespace ContentBlocks\Kit\Tests\Block;

use ContentBlocks\Form\Extension\CollectionFoldTypeExtension;
use ContentBlocks\Form\Extension\TranslatableFieldTypeExtension;
use ContentBlocks\Form\Type\Styling\BoxSpacingType;
use ContentBlocks\Form\Type\Styling\ResponsiveBoxSpacingType;
use ContentBlocks\Kit\Block\GalleryBlock;
use ContentBlocks\Kit\Block\ImageBlock;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\Forms;
use Symfony\Component\Validator\Validation;

/**
 * The kit's image radii name corners, not sides, and have a value per
 * viewport, like a column's.
 */
final class RadiusCornersTest extends TestCase
{
    /** @return iterable<string, array{class-string<ImageBlock|GalleryBlock>}> */
    public static function blocks(): iterable
    {
        yield 'image' => [ImageBlock::class];
        yield 'gallery' => [GalleryBlock::class];
    }

    /** @param class-string<ImageBlock|GalleryBlock> $class */
    #[DataProvider('blocks')]
    public function testTheRadiusIsLabelledByCornerOnEachViewport(string $class): void
    {
        $radius = $this->form($class, (new $class())->getDefaultData())->get('borderRadius');

        $this->assertInstanceOf(ResponsiveBoxSpacingType::class, $radius->getConfig()->getType()->getInnerType());
        foreach (['desktop', 'tablet', 'mobile'] as $viewport) {
            $this->assertTrue($radius->get($viewport)->getConfig()->getOption('corners'), $viewport);
            $this->assertSame(BoxSpacingType::MAX_RADIUS, $radius->get($viewport)->get('top')->getConfig()->getOption('attr')['max']);
        }
    }

    /** @param class-string<ImageBlock|GalleryBlock> $class */
    #[DataProvider('blocks')]
    public function testARadiusStoredBeforeViewportsOpensAsTheDesktopOne(string $class): void
    {
        $data = ['borderRadius' => ['top' => 18, 'right' => 18, 'bottom' => 18, 'left' => 18, 'linked' => true]]
            + (new $class())->getDefaultData();

        $radius = $this->form($class, $data)->get('borderRadius');

        $this->assertSame(18, $radius->get('desktop')->get('top')->getData());
        $this->assertNull($radius->get('mobile')->get('top')->getData());
    }

    /**
     * @param class-string<ImageBlock|GalleryBlock> $class
     * @param array<string, mixed>                  $data
     */
    private function form(string $class, array $data): FormInterface
    {
        $factory = Forms::createFormFactoryBuilder()
            ->addExtension(new ValidatorExtension(Validation::createValidator()))
            ->addTypeExtension(new TranslatableFieldTypeExtension())
            ->addTypeExtension(new \ContentBlocks\Form\Extension\SidebarLayoutTypeExtension())
            ->addTypeExtension(new CollectionFoldTypeExtension())
            ->getFormFactory();
        $builder = $factory->createBuilder(FormType::class, $data, ['data_class' => null]);
        (new $class())->buildForm($builder, $data);

        return $builder->getForm();
    }
}
