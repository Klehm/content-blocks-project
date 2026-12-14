<?php

declare(strict_types=1);

namespace ContentBlocks\Tests\Slider;

use ContentBlocks\Form\Type\SliderOptionsType;
use ContentBlocks\Slider\BlockSlider;
use ContentBlocks\Twig\SliderExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Forms;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\Contracts\Translation\TranslatorTrait;

final class BlockSliderTest extends TestCase
{
    public function testTheDefaultsAreASliderEverywhereOneSlideAtATime(): void
    {
        $this->assertSame([
            'class' => 'cb-slider cb-slider-d-on cb-slider-t-on cb-slider-m-on',
            'style' => '--cb-slides-d: 1; --cb-slides-t: 1; --cb-slides-m: 1; '
                . '--cb-slide-peek-d: 0%; --cb-slide-peek-t: 0%; --cb-slide-peek-m: 0%',
            'config' => ['controls' => 'both', 'autoplay' => 0, 'loop' => false],
        ], BlockSlider::view(null));
    }

    // The product list: a grid on desktop, a card and a half on a phone.
    public function testASliderOnMobileOnlyWithAGlimpse(): void
    {
        $view = BlockSlider::view([
            'enabled' => ['desktop' => false, 'tablet' => null, 'mobile' => true],
            'perView' => ['desktop' => 3, 'mobile' => 1],
            'peek' => ['mobile' => 33],
            'controls' => 'none',
            'autoplay' => '5',
            'loop' => true,
        ]);

        $this->assertSame('cb-slider cb-slider-d-off cb-slider-t-off cb-slider-m-on', $view['class']);
        $this->assertStringContainsString('--cb-slides-d: 3; --cb-slides-t: 3; --cb-slides-m: 1', $view['style']);
        $this->assertStringContainsString('--cb-slide-peek-m: 33%', $view['style']);
        $this->assertSame(['controls' => 'none', 'autoplay' => 5, 'loop' => true], $view['config']);
    }

    public function testStoredValuesOutOfRangeAreBroughtBack(): void
    {
        $view = BlockSlider::view([
            'perView' => ['desktop' => 40, 'tablet' => 0],
            'peek' => ['desktop' => 90, 'mobile' => -5],
            'controls' => 'everything',
            'autoplay' => 999,
            'loop' => 'yes',
        ]);

        $this->assertStringContainsString('--cb-slides-d: 6; --cb-slides-t: 6', $view['style']);
        $this->assertStringContainsString('--cb-slide-peek-d: 60%; --cb-slide-peek-t: 60%; --cb-slide-peek-m: 60%', $view['style']);
        $this->assertSame(['controls' => 'both', 'autoplay' => 60, 'loop' => false], $view['config']);
    }

    public function testTheTwigFunctionGivesTheConfigWithTranslatedLabels(): void
    {
        $translator = new class () implements TranslatorInterface {
            use TranslatorTrait;

            public function trans(?string $id, array $parameters = [], ?string $domain = null, ?string $locale = null): string
            {
                return strtoupper((string) $id);
            }
        };

        $slider = (new SliderExtension($translator))->slider(['loop' => true]);
        $config = json_decode($slider['config'], true);

        $this->assertTrue($config['loop']);
        $this->assertSame('CB.SLIDER.NEXT', $config['labels']['next']);
        $this->assertArrayNotHasKey('labels', json_decode((new SliderExtension())->slider([])['config'], true));
    }

    public function testTheFormStartsFromTheDefaultsAndSavesEveryKey(): void
    {
        $form = Forms::createFormFactory()->create(SliderOptionsType::class, null);

        $this->assertTrue($form->get('enabled')->get('desktop')->getData());
        $this->assertSame(1, $form->get('perView')->get('desktop')->getData());

        $form->submit([
            'enabled' => ['desktop' => null, 'tablet' => '', 'mobile' => $this->choiceValue($form, true)],
            'perView' => ['desktop' => '3', 'tablet' => '', 'mobile' => '1'],
            'peek' => ['desktop' => '0', 'tablet' => '', 'mobile' => '33'],
            'controls' => 'arrows',
            'autoplay' => '4',
            'loop' => '1',
        ]);

        $this->assertTrue($form->isSynchronized());
        $this->assertSame([
            'enabled' => ['desktop' => false, 'tablet' => null, 'mobile' => true],
            'perView' => ['desktop' => 3, 'tablet' => null, 'mobile' => 1],
            'peek' => ['desktop' => 0, 'tablet' => null, 'mobile' => 33],
            'controls' => 'arrows',
            'autoplay' => 4,
            'loop' => true,
        ], $form->getData());
    }

    private function choiceValue(\Symfony\Component\Form\FormInterface $form, bool $value): string
    {
        foreach ($form->createView()['enabled']['mobile']->vars['choices'] as $choice) {
            if ($choice->data === $value) {
                return $choice->value;
            }
        }

        throw new \LogicException('no choice');
    }
}
