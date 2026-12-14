<?php

declare(strict_types=1);

namespace ContentBlocks\Tests\Section;

use ContentBlocks\Entity\Section;
use ContentBlocks\Section\BuiltInSectionDecorator;
use ContentBlocks\Section\SectionDecoration;
use ContentBlocks\Section\SectionDecoratorCollection;
use ContentBlocks\Section\SectionDecoratorInterface;
use ContentBlocks\Section\SectionStyle;
use ContentBlocks\Section\SectionStyleProviderInterface;
use ContentBlocks\Section\SectionStyleRegistry;
use PHPUnit\Framework\TestCase;

final class SectionDecoratorTest extends TestCase
{
    public function testStyleRegistryMergesProviders(): void
    {
        $registry = new SectionStyleRegistry([
            new class () implements SectionStyleProviderInterface {
                public function getStyles(): array
                {
                    return [
                        new SectionStyle('hero', 'Hero', 'app-hero'),
                        new SectionStyle('callout', 'Callout', 'app-callout'),
                    ];
                }
            },
            new class () implements SectionStyleProviderInterface {
                public function getStyles(): array
                {
                    return [new SectionStyle('hero', 'Hero (overridden)', 'override-hero')];
                }
            },
        ]);

        $this->assertCount(2, $registry->all());
        // Later provider wins on name conflict.
        $this->assertSame('override-hero', $registry->get('hero')->cssClass);
        $this->assertSame('app-callout', $registry->get('callout')->cssClass);
        $this->assertSame(['Hero (overridden)' => 'hero', 'Callout' => 'callout'], $registry->getChoices());
    }

    public function testBuiltInDecoratorAppliesCustomClasses(): void
    {
        $decorator = new BuiltInSectionDecorator(new SectionStyleRegistry());
        $section = new Section();

        $deco = $decorator->decorate(['classes' => 'foo bar  baz'], $section);

        $this->assertSame('foo bar baz', $deco->classString());
        $this->assertSame('', $deco->styleString());
    }

    public function testBuiltInDecoratorFlagsTheTabsAndAccordionDisplays(): void
    {
        $decorator = new BuiltInSectionDecorator(new SectionStyleRegistry([]));

        $tabs = $decorator->decorate(['display' => 'tabs'], new Section());
        $accordion = $decorator->decorate(['display' => 'accordion'], new Section());
        $grid = $decorator->decorate(['display' => 'grid'], new Section());
        $bogus = $decorator->decorate(['display' => 'carousel'], new Section());

        $this->assertContains('cb-section--display-tabs', $tabs->classes);
        $this->assertNotContains('cb-section--display-tabs', $grid->classes);
        $this->assertNotContains('cb-section--display-tabs', $bogus->classes);
        $this->assertContains('cb-section--display-accordion', $accordion->classes);
        $this->assertNotContains('cb-section--display-tabs', $accordion->classes);
        $this->assertSame([], $grid->classes);
    }

    /** Tabs and accordion stack nothing, so only a grid reverses. */
    public function testBuiltInDecoratorReversesAGridOnMobile(): void
    {
        $decorator = new BuiltInSectionDecorator(new SectionStyleRegistry([]));

        $grid = $decorator->decorate(['reverseOnMobile' => true], new Section());
        $tabs = $decorator->decorate(['reverseOnMobile' => true, 'display' => 'tabs'], new Section());
        $truthy = $decorator->decorate(['reverseOnMobile' => '1'], new Section());

        $this->assertContains('cb-section--reverse-mobile', $grid->classes);
        $this->assertNotContains('cb-section--reverse-mobile', $tabs->classes);
        $this->assertNotContains('cb-section--reverse-mobile', $truthy->classes);
    }

    public function testAUniformSectionKeepsItsSingleDisplayClass(): void
    {
        $decorator = new BuiltInSectionDecorator(new SectionStyleRegistry([]));

        $slider = $decorator->decorate(['display' => 'slider'], new Section());
        $tabs = $decorator->decorate(['display' => 'tabs', 'displayMobile' => 'tabs'], new Section());

        $this->assertSame(['cb-section--display-slider'], $slider->classes);
        $this->assertSame(['cb-section--display-tabs'], $tabs->classes);
    }

    public function testAnAnchorBecomesTheSectionId(): void
    {
        $decorator = new BuiltInSectionDecorator(new SectionStyleRegistry([]));

        $this->assertSame(['id' => 'faq'], $decorator->decorate(['anchor' => 'faq'], new Section())->attributes);
        $this->assertSame([], $decorator->decorate(['anchor' => 'f aq"'], new Section())->attributes);
        $this->assertSame([], $decorator->decorate([], new Section())->attributes);
    }

    public function testThePeekOnlyMarksASlider(): void
    {
        $decorator = new BuiltInSectionDecorator(new SectionStyleRegistry([]));

        $slider = $decorator->decorate(['display' => 'slider', 'sliderPeek' => true], new Section());
        $mobile = $decorator->decorate(['displayMobile' => 'slider', 'sliderPeek' => true], new Section());
        $grid = $decorator->decorate(['sliderPeek' => true], new Section());
        $off = $decorator->decorate(['display' => 'slider'], new Section());

        $this->assertContains('cb-section--slider-peek', $slider->classes);
        $this->assertContains('cb-section--slider-peek', $mobile->classes);
        $this->assertNotContains('cb-section--slider-peek', $grid->classes);
        $this->assertSame(['cb-section--display-slider'], $off->classes);
    }

    public function testCenteringNeedsTheGlimpse(): void
    {
        $decorator = new BuiltInSectionDecorator(new SectionStyleRegistry([]));
        $center = ['display' => 'slider', 'sliderCenter' => true];

        $this->assertContains(
            'cb-section--slider-center',
            $decorator->decorate($center + ['sliderPeek' => true], new Section())->classes,
        );
        $this->assertNotContains('cb-section--slider-center', $decorator->decorate($center, new Section())->classes);
    }

    public function testASectionThatChangesNamesEveryViewportResolved(): void
    {
        $decorator = new BuiltInSectionDecorator(new SectionStyleRegistry([]));

        $deco = $decorator->decorate(['displayMobile' => 'slider'], new Section());

        $this->assertSame([
            'cb-section--display-grid',
            'cb-section--responsive',
            'cb-section--t-grid',
            'cb-section--m-slider',
        ], $deco->classes);
    }

    public function testATabWithColumnTabsStacksThemOnAPhone(): void
    {
        $decorator = new BuiltInSectionDecorator(new SectionStyleRegistry([]));

        $deco = $decorator->decorate(['tab' => true, 'display' => 'tabs'], new Section());

        $this->assertSame([
            'cb-section--display-tabs',
            'cb-section--responsive',
            'cb-section--t-tabs',
            'cb-section--m-grid',
        ], $deco->classes);
    }

    public function testASliderAtAnyViewportEmitsTheSlidesPerViewport(): void
    {
        $decorator = new BuiltInSectionDecorator(new SectionStyleRegistry([]));

        $deco = $decorator->decorate([
            'display' => 'grid',
            'displayMobile' => 'slider',
            'sliderPerView' => ['desktop' => 3, 'mobile' => 1],
        ], new Section());
        $grid = $decorator->decorate(['sliderPerView' => ['desktop' => 3]], new Section());

        $this->assertSame(
            '--cb-slides-d:3;--cb-slides-t:3;--cb-slides-m:1;',
            $deco->styleString(),
        );
        $this->assertSame('', $grid->styleString());
    }

    /** Only a mobile grid stacks its columns, whatever desktop shows. */
    public function testReverseOnMobileFollowsTheMobileDisplay(): void
    {
        $decorator = new BuiltInSectionDecorator(new SectionStyleRegistry([]));

        $sliderToGrid = $decorator->decorate(
            ['display' => 'slider', 'displayMobile' => 'grid', 'reverseOnMobile' => true],
            new Section(),
        );
        $gridToSlider = $decorator->decorate(
            ['displayMobile' => 'slider', 'reverseOnMobile' => true],
            new Section(),
        );

        $this->assertContains('cb-section--reverse-mobile', $sliderToGrid->classes);
        $this->assertNotContains('cb-section--reverse-mobile', $gridToSlider->classes);
    }

    public function testBuiltInDecoratorAppliesCenteredWidth(): void
    {
        $decorator = new BuiltInSectionDecorator(new SectionStyleRegistry());
        $section = new Section();

        $deco = $decorator->decorate(
            ['widthMode' => 'centered', 'maxWidth' => 1100],
            $section,
        );

        $this->assertSame('cb-section--centered', $deco->classString());
        // The cap is emitted as a CSS var the inner `.cb-row` reads — the
        // <section> stays full-width so its background bleeds edge to edge.
        $this->assertSame('--cb-row-max-w:1100px;', $deco->styleString());
    }

    public function testBuiltInDecoratorIgnoresMaxWidthWhenFullWidth(): void
    {
        $decorator = new BuiltInSectionDecorator(new SectionStyleRegistry());
        $section = new Section();

        $deco = $decorator->decorate(['widthMode' => 'full', 'maxWidth' => 999], $section);

        $this->assertSame('', $deco->styleString());
        $this->assertSame('', $deco->classString());
    }

    public function testBuiltInDecoratorFallsBackToDefaultMaxWidthWhenCenteredAndKeyMissing(): void
    {
        $decorator = new BuiltInSectionDecorator(new SectionStyleRegistry());
        $section = new Section();

        // BlockRenderer::withoutDefaults() strips the key when the saved
        // value equals the default, so a freshly-created centered section
        // always reaches the decorator with no `maxWidth` key.
        $deco = $decorator->decorate(['widthMode' => 'centered'], $section);

        $this->assertSame('cb-section--centered', $deco->classString());
        $this->assertSame('--cb-row-max-w:1320px;', $deco->styleString());
    }

    public function testBuiltInDecoratorHonorsCustomDefaultMaxWidth(): void
    {
        // Hosts override via the parameter — verify the constructor arg
        // is what's actually consulted.
        $decorator = new BuiltInSectionDecorator(new SectionStyleRegistry(), 1400);
        $section = new Section();

        $deco = $decorator->decorate(['widthMode' => 'centered'], $section);

        $this->assertSame('--cb-row-max-w:1400px;', $deco->styleString());
    }

    public function testBuiltInDecoratorHonorsCustomDefaultWidthMode(): void
    {
        // Host flips the project default to 'centered' — a section whose
        // settings carry no explicit widthMode is centered, not full.
        $decorator = new BuiltInSectionDecorator(new SectionStyleRegistry(), 1200, 'centered');
        $section = new Section();

        $deco = $decorator->decorate([], $section);

        $this->assertSame('cb-section--centered', $deco->classString());
        $this->assertSame('--cb-row-max-w:1200px;', $deco->styleString());
    }

    public function testBuiltInDecoratorTreatsExplicitZeroMaxWidthAsNoCap(): void
    {
        // The user can opt out of any cap by typing 0 — the key is present
        // but the value is non-positive, so no max-width style is emitted.
        $decorator = new BuiltInSectionDecorator(new SectionStyleRegistry());
        $section = new Section();

        $deco = $decorator->decorate(['widthMode' => 'centered', 'maxWidth' => 0], $section);

        $this->assertSame('cb-section--centered', $deco->classString());
        $this->assertSame('', $deco->styleString());
    }

    public function testBuiltInDecoratorAppliesNamedStylePreset(): void
    {
        $registry = new SectionStyleRegistry([
            new class () implements SectionStyleProviderInterface {
                public function getStyles(): array
                {
                    return [new SectionStyle('hero', 'Hero', 'cb-style-hero')];
                }
            },
        ]);
        $decorator = new BuiltInSectionDecorator($registry);
        $section = new Section();

        $deco = $decorator->decorate(['styleName' => 'hero'], $section);

        $this->assertStringContainsString('cb-style-hero', $deco->classString());
    }

    public function testBuiltInDecoratorIgnoresUnknownStyleName(): void
    {
        $registry = new SectionStyleRegistry();
        $decorator = new BuiltInSectionDecorator($registry);
        $section = new Section();

        $deco = $decorator->decorate(['styleName' => 'does-not-exist'], $section);

        $this->assertSame('', $deco->classString());
    }

    public function testCollectionMergesDecoratorsInOrder(): void
    {
        $first = new class () implements SectionDecoratorInterface {
            public function decorate(array $settings, Section $section): SectionDecoration
            {
                return new SectionDecoration(
                    classes: ['a'],
                    inlineStyles: ['color' => 'red'],
                    attributes: ['data-x' => '1'],
                );
            }
        };
        $second = new class () implements SectionDecoratorInterface {
            public function decorate(array $settings, Section $section): SectionDecoration
            {
                return new SectionDecoration(classes: ['b'], inlineStyles: ['color' => 'blue']);
            }
        };

        $collection = new SectionDecoratorCollection([$first, $second]);
        $deco = $collection->decorate([], new Section());

        $this->assertSame('a b', $deco->classString());
        // Later decorator wins on inlineStyles property name conflict.
        $this->assertSame('color:blue;', $deco->styleString());
        $this->assertSame(['data-x' => '1'], $deco->attributes);
    }

    public function testHostSettingExtensionFlowsThroughCollection(): void
    {
        // Sketches the host-extension contract: a custom decorator reads a
        // free-form setting key and returns a decoration. The framework
        // doesn't need to know the key in advance.
        $bgColor = new class () implements SectionDecoratorInterface {
            public function decorate(array $settings, Section $section): SectionDecoration
            {
                $color = $settings['backgroundColor'] ?? null;
                if (!\is_string($color) || $color === '') {
                    return new SectionDecoration();
                }

                return new SectionDecoration(inlineStyles: ['background-color' => $color]);
            }
        };

        $collection = new SectionDecoratorCollection([
            new BuiltInSectionDecorator(new SectionStyleRegistry()),
            $bgColor,
        ]);

        $deco = $collection->decorate(
            ['classes' => 'wrap', 'backgroundColor' => '#fafafa'],
            new Section(),
        );

        $this->assertSame('wrap', $deco->classString());
        $this->assertSame('background-color:#fafafa;', $deco->styleString());
    }

    /**
     * Mirrors the host-app extension scenario implemented in the Symfony
     * sandbox (App\Form\Extension\SectionSettingsBackgroundColorExtension):
     * a Symfony FormTypeExtension on SectionSettingsType adds a custom
     * field, and that field's value lands as a free-form key in the
     * section settings JSON — to be picked up later by a decorator.
     */
    public function testHostFormExtensionAddsCustomFieldToSectionSettingsType(): void
    {
        $extension = new class () extends \Symfony\Component\Form\AbstractTypeExtension {
            public static function getExtendedTypes(): iterable
            {
                return [\ContentBlocks\Form\Type\SectionSettingsType::class];
            }
            public function buildForm(\Symfony\Component\Form\FormBuilderInterface $builder, array $options): void
            {
                $builder->add('backgroundColor', \Symfony\Component\Form\Extension\Core\Type\ColorType::class, ['required' => false]);
            }
        };

        $factory = \Symfony\Component\Form\Forms::createFormFactoryBuilder()
            ->addType(new \ContentBlocks\Form\Type\SectionSettingsType(new SectionStyleRegistry()))
            ->addTypeExtension($extension)
            ->getFormFactory();

        $form = $factory->create(\ContentBlocks\Form\Type\SectionSettingsType::class);

        // Built-in fields stay…
        $this->assertTrue($form->has('classes'));
        $this->assertTrue($form->has('widthMode'));
        $this->assertTrue($form->has('maxWidth'));
        // …and the host extension's field is wired in alongside.
        $this->assertTrue($form->has('backgroundColor'));

        // Submit with a value and verify it's preserved end-to-end.
        $form->submit([
            'classes' => 'demo',
            'widthMode' => 'centered',
            'maxWidth' => 1100,
            'backgroundColor' => '#fafafa',
        ]);

        $this->assertTrue($form->isValid(), (string) $form->getErrors(true, false));
        $data = $form->getData();
        $this->assertSame('#fafafa', $data['backgroundColor']);
    }

    /** A viewport that is unset, or not a grid, keeps its own widths. */
    public function testColumnsPerRow(): void
    {
        $decorate = static fn (array $settings): SectionDecoration
            => (new BuiltInSectionDecorator(new SectionStyleRegistry()))->decorate($settings, new Section());

        $this->assertSame('', $decorate(['columnsPerRow' => 'x'])->classString());

        $deco = $decorate(['columnsPerRow' => ['desktop' => 3, 'mobile' => 40]]);
        $this->assertSame('cb-section--cols-d cb-section--cols-m', $deco->classString());
        $this->assertSame('--cb-cols-d:3;--cb-cols-m:6;', $deco->styleString());

        $this->assertSame('--cb-cols-d:4;', $decorate(['columnsPerRow' => 4])->styleString());

        $slider = $decorate(['displayMobile' => 'slider', 'columnsPerRow' => ['desktop' => 3, 'mobile' => 2]]);
        $this->assertStringNotContainsString('--cb-cols-m', $slider->styleString());

        // Tabs of a section group stack on a phone, each under its title.
        $stacked = $decorate(['tab' => true, 'display' => 'tabs', 'columnsPerRow' => ['mobile' => 2]]);
        $this->assertStringNotContainsString('cols-m', $stacked->classString());
    }

    public function testReverseOnMobileIsForStackedColumns(): void
    {
        $decorator = new BuiltInSectionDecorator(new SectionStyleRegistry());
        $classes = static fn (int $mobile): string => $decorator->decorate(
            ['reverseOnMobile' => true, 'columnsPerRow' => ['mobile' => $mobile]],
            new Section(),
        )->classString();

        $this->assertStringContainsString('cb-section--reverse-mobile', $classes(1));
        $this->assertStringNotContainsString('cb-section--reverse-mobile', $classes(2));
    }

    public function testThePeekSizeIsClampedAndNeedsThePeek(): void
    {
        $decorator = new BuiltInSectionDecorator(new SectionStyleRegistry());
        $style = static fn (array $settings): string => $decorator
            ->decorate(['display' => 'slider'] + $settings, new Section())->styleString();

        $this->assertStringContainsString('--cb-slide-peek-size:20%;', $style(['sliderPeek' => true, 'sliderPeekSize' => 20]));
        $this->assertStringContainsString('--cb-slide-peek-size:45%;', $style(['sliderPeek' => true, 'sliderPeekSize' => 90]));
        $this->assertStringNotContainsString('peek', $style(['sliderPeek' => true]));
        $this->assertStringNotContainsString('peek', $style(['sliderPeekSize' => 20]));
    }

    public function testAHiddenSection(): void
    {
        $decorator = new BuiltInSectionDecorator(new SectionStyleRegistry());
        $classes = static fn (array $settings): string => $decorator
            ->decorate($settings, new Section())->classString();

        $this->assertSame('cb-hide-d cb-hide-m', $classes(['hiddenOn' => ['mobile', 'desktop', 'x"']]));
        $this->assertSame('', $classes(['hiddenOn' => 'mobile']));
        $this->assertSame('', $classes(['hiddenOn' => ['mobile'], 'tab' => true]), 'its tab would stay');
    }
}
