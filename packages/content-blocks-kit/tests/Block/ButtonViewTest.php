<?php

declare(strict_types=1);

namespace ContentBlocks\Kit\Tests\Block;

use ContentBlocks\Form\Type\ResponsiveType;
use ContentBlocks\Kit\Block\ButtonBlock;
use ContentBlocks\Kit\RichText\RichTextSanitizerFactory;
use ContentBlocks\Kit\Twig\ChoiceTokenExtension;
use ContentBlocks\Kit\Twig\RadiusExtension;
use ContentBlocks\Kit\Twig\SafeContentExtension;
use ContentBlocks\Twig\ColorToneExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Forms;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

final class ButtonViewTest extends TestCase
{
    public function testFullWidthPerViewport(): void
    {
        $this->assertSame('', $this->width(false));
        // Every viewport: the class it always had.
        $this->assertSame(' cb-kit-btn--block', $this->width(true));
        $this->assertSame(' cb-kit-btn--block', $this->width(['desktop' => true]));
        $this->assertSame(' cb-kit-btn--block-m', $this->width(['desktop' => false, 'mobile' => true]));
        $this->assertSame(
            ' cb-kit-btn--block-d cb-kit-btn--block-t',
            $this->width(['desktop' => true, 'tablet' => null, 'mobile' => false]),
        );
    }

    public function testTheFieldIsASwitchPerViewport(): void
    {
        $block = new ButtonBlock();
        $data = ['fullWidth' => true] + $block->getDefaultData();
        $builder = Forms::createFormFactoryBuilder()
            ->addExtension(new \Symfony\Component\Form\Extension\Validator\ValidatorExtension(\Symfony\Component\Validator\Validation::createValidator()))
            ->addTypeExtension(new \ContentBlocks\Form\Extension\TranslatableFieldTypeExtension())
            ->addTypeExtension(new \ContentBlocks\Form\Extension\SidebarLayoutTypeExtension())
            ->addTypeExtension(new \ContentBlocks\Form\Extension\CollectionFoldTypeExtension())
            ->getFormFactory()
            ->createBuilder(FormType::class, $data);
        $block->buildForm($builder, $data);
        $form = $builder->getForm();

        $this->assertInstanceOf(ResponsiveType::class, $form->get('fullWidth')->getConfig()->getType()->getInnerType());
        $this->assertTrue($form->get('fullWidth')->get('desktop')->getData());
        $this->assertNull($form->get('fullWidth')->get('mobile')->getData());
    }

    private function width(mixed $fullWidth): string
    {
        $html = $this->render(['fullWidth' => $fullWidth]);

        return preg_match('/class="cb-kit-btn cb-kit-btn--primary cb-kit-btn--md([^"]*)"/', $html, $m) ? $m[1] : 'none';
    }

    /** @param array<string, mixed> $data */
    private function render(array $data): string
    {
        $loader = new FilesystemLoader();
        $loader->addPath(\dirname(__DIR__, 2) . '/templates', 'ContentBlocksKit');
        $env = new Environment($loader, ['strict_variables' => true]);
        $env->addExtension(new ChoiceTokenExtension());
        $env->addExtension(new RadiusExtension());
        $env->addExtension(new \ContentBlocks\Twig\LanguageExtension());
        $env->addExtension(new SafeContentExtension(RichTextSanitizerFactory::create()));
        $env->addExtension(new ColorToneExtension());

        return $env->render('@ContentBlocksKit/block/button/view.html.twig', [
            'data' => $data + (new ButtonBlock())->getDefaultData(),
        ]);
    }
}
