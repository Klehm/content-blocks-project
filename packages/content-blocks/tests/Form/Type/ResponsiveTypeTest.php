<?php

declare(strict_types=1);

namespace ContentBlocks\Tests\Form\Type;

use ContentBlocks\Form\Type\ResponsiveType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\PreloadedExtension;
use Symfony\Component\Form\Test\TypeTestCase;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\Contracts\Translation\TranslatorTrait;

final class ResponsiveTypeTest extends TypeTestCase
{
    protected function getExtensions(): array
    {
        $translator = new class () implements TranslatorInterface {
            use TranslatorTrait;

            public function trans(?string $id, array $parameters = [], ?string $domain = null, ?string $locale = null): string
            {
                return $domain . ':' . $id;
            }
        };

        return [new PreloadedExtension([new ResponsiveType($translator)], [])];
    }

    public function testOneEntryPerViewportStoredAsThreeKeys(): void
    {
        $form = $this->factory->create(ResponsiveType::class, null, [
            'entry_type' => IntegerType::class,
            'entry_options' => ['attr' => ['min' => 1]],
        ]);

        $form->submit(['desktop' => '3', 'tablet' => '', 'mobile' => '1']);

        $this->assertTrue($form->isSynchronized());
        $this->assertSame(['desktop' => 3, 'tablet' => null, 'mobile' => 1], $form->getData());
        $this->assertSame(['min' => 1], $form->get('tablet')->getConfig()->getOption('attr'));
    }

    // A setting moved to viewports opens on what a page already stores.
    public function testAPlainStoredValueIsTheDesktops(): void
    {
        $form = $this->factory->create(ResponsiveType::class, 335, ['entry_type' => IntegerType::class]);

        $this->assertSame(335, $form->get('desktop')->getData());
        $this->assertNull($form->get('mobile')->getData());
    }

    public function testAChoiceBelowDesktopOffersAsAbove(): void
    {
        $form = $this->factory->create(ResponsiveType::class, ['desktop' => 'auto'], [
            'entry_type' => ChoiceType::class,
            'entry_options' => [
                'choices' => ['Auto' => 'auto', 'Full' => 'full'],
                'translation_domain' => 'kit',
            ],
        ]);

        $this->assertSame('', $form->get('desktop')->getConfig()->getOption('placeholder'));
        $this->assertSame(
            'content_blocks:cb.responsive.inherit',
            $form->get('mobile')->getConfig()->getOption('placeholder'),
        );

        $form->submit(['desktop' => 'auto', 'tablet' => '', 'mobile' => 'full']);
        $this->assertSame(['desktop' => 'auto', 'tablet' => null, 'mobile' => 'full'], $form->getData());
    }

    public function testACheckboxBelowDesktopIsThreeWay(): void
    {
        $form = $this->factory->create(ResponsiveType::class, ['desktop' => true], [
            'entry_type' => CheckboxType::class,
        ]);

        $this->assertInstanceOf(CheckboxType::class, $form->get('desktop')->getConfig()->getType()->getInnerType());
        $this->assertInstanceOf(ChoiceType::class, $form->get('tablet')->getConfig()->getType()->getInnerType());

        $mobile = $form->createView()['mobile'];
        $values = array_map(static fn ($c) => $c->value, $mobile->vars['choices']);
        $form->submit(['desktop' => '1', 'tablet' => '', 'mobile' => $values[1]]);

        $this->assertSame(['desktop' => true, 'tablet' => null, 'mobile' => false], $form->getData());
    }

    public function testWithoutInheritanceNothingSaysAsAbove(): void
    {
        $form = $this->factory->create(ResponsiveType::class, null, [
            'entry_type' => ChoiceType::class,
            'entry_options' => ['choices' => ['A' => 'a']],
            'inherit' => false,
        ]);

        $this->assertSame('', $form->get('tablet')->getConfig()->getOption('placeholder'));
        $this->assertFalse($form->createView()->vars['cb_inherit']);
    }

    public function testViewportOptionsWinOverEntryOptions(): void
    {
        $form = $this->factory->create(ResponsiveType::class, null, [
            'entry_type' => IntegerType::class,
            'entry_options' => ['attr' => ['placeholder' => '']],
            'viewport_options' => ['desktop' => ['attr' => ['placeholder' => '1']]],
        ]);

        $this->assertSame(['placeholder' => '1'], $form->get('desktop')->getConfig()->getOption('attr'));
        $this->assertSame(['placeholder' => ''], $form->get('mobile')->getConfig()->getOption('attr'));
    }
}
