<?php

declare(strict_types=1);

namespace ContentBlocks\Tests\Slider;

use ContentBlocks\Form\Type\SliderOptionsType;
use ContentBlocks\Slider\BlockSlider;
use ContentBlocks\Slider\SliderFields;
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
            'continuous' => '1',
            'speed' => '60',
            'hoverSpeed' => '0',
            'direction' => 'backward',
            'hidePause' => '1',
            'step' => 'page',
            'center' => '1',
            'drag' => '1',
            'indicator' => 'progress',
            'gap' => ['desktop' => '24', 'tablet' => '', 'mobile' => '8'],
        ]);

        $this->assertTrue($form->isSynchronized());
        $this->assertSame([
            'enabled' => ['desktop' => false, 'tablet' => null, 'mobile' => true],
            'perView' => ['desktop' => 3, 'tablet' => null, 'mobile' => 1],
            'peek' => ['desktop' => 0, 'tablet' => null, 'mobile' => 33],
            'controls' => 'arrows',
            'autoplay' => 4,
            'loop' => true,
            'continuous' => true,
            'speed' => 60,
            'hoverSpeed' => 0,
            'direction' => 'backward',
            'hidePause' => true,
            'step' => 'page',
            'center' => true,
            'drag' => true,
            'indicator' => 'progress',
            'gap' => ['desktop' => 24, 'tablet' => null, 'mobile' => 8],
        ], $form->getData());
    }

    public function testAContinuousSliderGetsItsSpeedInTheConfig(): void
    {
        $this->assertSame(
            ['controls' => 'both', 'autoplay' => 0, 'loop' => false, 'continuous' => 40],
            BlockSlider::view(['continuous' => true])['config'],
        );
        $this->assertSame(25, BlockSlider::view(['continuous' => true, 'speed' => '25'])['config']['continuous']);
        $this->assertSame(400, BlockSlider::view(['continuous' => true, 'speed' => 9000])['config']['continuous']);
        // Off, or not a real true: the config a slider had before.
        $this->assertArrayNotHasKey('continuous', BlockSlider::view(['continuous' => 'yes', 'speed' => 80])['config']);
    }

    public function testTheGapAndTheCenterGoToTheContainer(): void
    {
        $view = BlockSlider::view([
            'gap' => ['desktop' => 24, 'mobile' => 400],
            'center' => true,
        ]);

        $this->assertStringEndsWith(' cb-slider--center', $view['class']);
        $this->assertStringContainsString(
            '--cb-slider-gap-d: 24px; --cb-slider-gap-t: 24px; --cb-slider-gap-m: 120px',
            $view['style'],
        );
        // Nothing set: the markup a block had before.
        $this->assertStringNotContainsString('gap', BlockSlider::view([])['style']);
        $this->assertStringNotContainsString('center', BlockSlider::view([])['class']);
    }

    public function testTheMotionAndCounterLabelsComeOnlyWhenUsed(): void
    {
        $extension = new SliderExtension(new class () implements TranslatorInterface {
            use TranslatorTrait;
        });
        $labels = static fn (array $options): array => array_keys(
            json_decode($extension->slider($options)['config'], true)['labels'],
        );

        $this->assertNotContains('pause', $labels([]));
        $this->assertNotContains('counter', $labels([]));
        $this->assertContains('pause', $labels(['autoplay' => 3]));
        $this->assertContains('play', $labels(['continuous' => true]));
        $this->assertContains('counter', $labels(['indicator' => 'counter']));
    }

    public function testAutoplayAndSpeedHideEachOtherInTheForm(): void
    {
        $view = Forms::createFormFactory()->create(SliderOptionsType::class, null)->createView();

        $this->assertSame('cb-condition', $view->vars['attr']['data-controller']);
        $this->assertSame('continuous:true', $view['speed']->vars['row_attr']['data-cb-condition']);
        $this->assertSame('continuous:false', $view['autoplay']->vars['row_attr']['data-cb-condition']);
    }

    public function testTheOptionsAreGroupedForTheSidebar(): void
    {
        $view = Forms::createFormFactory()->create(SliderOptionsType::class, null)->createView();

        $groups = [];
        foreach ($view->children as $name => $child) {
            $groups[$child->vars['cb_fold'] ?? ''][] = $name;
        }
        $this->assertSame([
            '' => ['enabled'],
            SliderFields::GROUP_SLIDES => ['perView', 'gap', 'peek', 'center'],
            SliderFields::GROUP_NAVIGATION => ['controls', 'indicator', 'step', 'loop', 'drag'],
            SliderFields::GROUP_MOTION => ['continuous', 'autoplay', 'speed', 'hoverSpeed', 'direction', 'hidePause'],
        ], $groups);
        $this->assertSame('cb.slider.options.peek_tooltip', $view['peek']->vars['cb_help_tooltip']);
        // Every option is in a group, and every hideable one exists.
        $this->assertSame([], array_diff(SliderFields::HIDEABLE, array_keys(SliderFields::GROUPS)));
        $this->assertSame(
            [],
            array_diff(array_keys(SliderOptionsType::DEFAULTS), array_keys(SliderFields::GROUPS), ['enabled']),
        );
    }

    public function testTheHostAndTheBlockHideOptionsAndStoredValuesStay(): void
    {
        $factory = Forms::createFormFactoryBuilder()
            ->addType(new SliderOptionsType(['drag', 'continuous']))
            ->getFormFactory();
        $form = $factory->create(
            SliderOptionsType::class,
            ['drag' => true, 'continuous' => true, 'speed' => 90, 'gap' => ['desktop' => 8]],
            ['hidden_options' => ['gap', 'peek', 'unknown']],
        );

        foreach (['drag', 'continuous', 'speed', 'hoverSpeed', 'direction', 'gap', 'peek', 'center'] as $name) {
            $this->assertFalse($form->has($name), $name);
        }
        foreach (['enabled', 'perView', 'controls', 'indicator', 'step', 'loop', 'autoplay', 'hidePause'] as $name) {
            $this->assertTrue($form->has($name), $name);
        }

        $form->submit(['perView' => ['desktop' => '3', 'tablet' => '', 'mobile' => ''], 'loop' => '1']);
        $data = $form->getData();
        $this->assertTrue($data['loop']);
        $this->assertTrue($data['drag']);
        $this->assertTrue($data['continuous']);
        $this->assertSame(90, $data['speed']);
        $this->assertSame(['desktop' => 8], $data['gap']);
        $this->assertSame(90, BlockSlider::view($data)['config']['continuous']);
    }

    public function testHidingAnOptionHidesTheOnesThatHangOnIt(): void
    {
        $this->assertSame(['peek', 'center'], SliderFields::hidden(['peek']));
        $this->assertSame(
            ['continuous', 'speed', 'hoverSpeed', 'direction'],
            SliderFields::hidden(['continuous', 'continuous']),
        );
        $this->assertSame([], SliderFields::hidden(['perView', 'enabled', 12, 'nope']));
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
