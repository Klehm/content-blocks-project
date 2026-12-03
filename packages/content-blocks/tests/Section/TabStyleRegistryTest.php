<?php

declare(strict_types=1);

namespace ContentBlocks\Tests\Section;

use ContentBlocks\Section\TabStyle;
use ContentBlocks\Section\TabStyleProviderInterface;
use ContentBlocks\Section\TabStyleRegistry;
use PHPUnit\Framework\TestCase;

final class TabStyleRegistryTest extends TestCase
{
    public function testTheBuiltInStylesComeFirstInOrder(): void
    {
        $this->assertSame(['underline', 'pills', 'cards'], array_keys((new TabStyleRegistry())->all()));
    }

    public function testConfigAddsRedrawsAndHidesStyles(): void
    {
        $registry = new TabStyleRegistry([], [
            'pills' => ['enabled' => false],
            'cards' => ['css_class' => 'my-cards'],
            'steps' => ['label' => 'Steps', 'fields' => [], 'template' => 'tabs/steps.html.twig'],
        ]);
        $all = $registry->all();

        $this->assertSame(['underline', 'cards', 'steps'], array_keys($all));
        // Unset keys keep the built-in's values.
        $this->assertSame('my-cards', $all['cards']->cssClass);
        $this->assertSame('cb.section.tab_style.cards', $all['cards']->label);
        $this->assertSame(TabStyle::FIELDS, $all['cards']->fields);
        $this->assertSame([], $all['steps']->fields);
        $this->assertSame('tabs/steps.html.twig', $all['steps']->template);
    }

    public function testAProviderWinsOnAName(): void
    {
        $provider = new class () implements TabStyleProviderInterface {
            public function getTabStyles(): iterable
            {
                yield new TabStyle('underline', 'Host underline', 'host-line');
            }
        };
        $registry = new TabStyleRegistry([$provider], ['underline' => ['css_class' => 'config-line']]);

        $this->assertSame('host-line', $registry->all()['underline']->cssClass);
    }

    public function testResolveFallsBackOnTheFirstOffered(): void
    {
        $registry = new TabStyleRegistry([], ['underline' => ['enabled' => false]]);

        $this->assertSame('cards', $registry->resolve('cards')->name);
        $this->assertSame('pills', $registry->resolve('gone')->name);
        $this->assertSame('pills', $registry->resolve(null)->name);
    }

    public function testRemovingEveryStyleStillLeavesOneToDrawAGroup(): void
    {
        $registry = new TabStyleRegistry([], array_fill_keys(['underline', 'pills', 'cards'], ['enabled' => false]));

        $this->assertSame('underline', $registry->resolve(null)->name);
    }

    public function testNamesShowingAField(): void
    {
        $registry = new TabStyleRegistry();

        $this->assertSame(['underline', 'cards'], $registry->namesShowing(TabStyle::FIELD_SUBTITLE));
        $this->assertSame(['underline', 'pills', 'cards'], $registry->namesShowing(TabStyle::FIELD_ICON));
    }

    public function testAStyleRefusesABadName(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new TabStyle('Cards', 'Cards');
    }

    public function testAStyleRefusesAnUnknownField(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new TabStyle('cards', 'Cards', '', ['badge']);
    }
}
