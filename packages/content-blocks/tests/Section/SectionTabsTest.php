<?php

declare(strict_types=1);

namespace ContentBlocks\Tests\Section;

use ContentBlocks\Entity\Section;
use ContentBlocks\Section\SectionTabs;
use PHPUnit\Framework\TestCase;

final class SectionTabsTest extends TestCase
{
    public function testACopyJoinsTheGroupItLandsNextTo(): void
    {
        $copy = new Section();
        $copy->setDraftSettings(['tab' => true, 'tabNewGroup' => true, 'tabStyle' => 'cards']);
        SectionTabs::joinNeighbours($copy);
        $this->assertSame(['tab' => true, 'tabStyle' => 'cards'], $copy->getDraftSettings());

        $plain = new Section();
        SectionTabs::joinNeighbours($plain);
        $this->assertNull($plain->getDraftSettings());
    }

    public function testASectionWithoutTheFlagIsNoTab(): void
    {
        $this->assertNull(SectionTabs::fromSettings([]));
        $this->assertNull(SectionTabs::fromSettings(['tab' => 'yes', 'tabTitle' => 'A']));
    }

    public function testATabTrimsItsTextsAndDropsBlankOnes(): void
    {
        $settings = ['tab' => true, 'tabTitle' => '  Pricing ', 'tabSubtitle' => ' ', 'tabStyle' => 'cards'];

        $this->assertSame(
            [
                'title' => 'Pricing',
                'subtitle' => null,
                'icon' => null,
                'newGroup' => false,
                'style' => 'cards',
                'settings' => $settings,
            ],
            SectionTabs::fromSettings($settings),
        );
    }

    public function testConsecutiveTabsMakeOneGroupBetweenPlainSections(): void
    {
        $items = SectionTabs::group([
            self::section(1),
            self::section(2, tab: true),
            self::section(3, tab: true),
            self::section(4),
        ]);

        $this->assertSame([1], self::ids($items[0]));
        $this->assertSame('2', $items[1]['tabs']['id'] ?? null);
        $this->assertSame([2, 3], self::ids($items[1]));
        $this->assertSame(0, $items[1]['tabs']['open']);
        $this->assertSame([4], self::ids($items[2]));
    }

    public function testANewGroupSplitsAdjacentTabs(): void
    {
        $items = SectionTabs::group([
            self::section(1, tab: true),
            self::section(2, tab: true, newGroup: true),
            self::section(3, tab: true),
        ]);

        $this->assertSame([[1], [2, 3]], array_map(self::ids(...), $items));
    }

    public function testADeletedSectionNeitherSplitsNorStartsAGroup(): void
    {
        $items = SectionTabs::group([
            self::section(1, deleted: true, tab: true),
            self::section(2, tab: true),
            self::section(3, deleted: true),
            self::section(4, tab: true),
        ]);

        $this->assertCount(2, $items);
        $this->assertArrayHasKey('section', $items[0]);
        $this->assertSame([2, 3, 4], self::ids($items[1]));
        $this->assertSame(0, $items[1]['tabs']['open']);
    }

    public function testAGroupStopsAtTheTabCap(): void
    {
        $sections = [];
        for ($i = 1; $i <= SectionTabs::MAX_TABS + 1; ++$i) {
            $sections[] = self::section($i, tab: true);
        }
        $items = SectionTabs::group($sections);

        $this->assertCount(2, $items);
        $this->assertCount(SectionTabs::MAX_TABS, $items[0]['tabs']['sections'] ?? []);
    }

    public function testGroupOfNamesTheFirstTabAndItsStyle(): void
    {
        $sections = [
            self::section(1),
            self::section(2, tab: true, style: 'cards'),
            self::section(3, tab: true, style: 'pills'),
        ];

        $this->assertNull(SectionTabs::groupOf($sections, 1));
        $this->assertSame(['first' => 2, 'style' => 'cards'], SectionTabs::groupOf($sections, 2));
        // A later tab's own style is not the group's.
        $this->assertSame(['first' => 2, 'style' => 'cards'], SectionTabs::groupOf($sections, 3));
    }

    /**
     * @return array{id: int, deleted: bool, tab: array<string, mixed>|null}
     */
    private static function section(
        int $id,
        bool $deleted = false,
        bool $tab = false,
        bool $newGroup = false,
        ?string $style = null,
    ): array {
        return [
            'id' => $id,
            'deleted' => $deleted,
            'tab' => $tab ? ['title' => null, 'newGroup' => $newGroup, 'style' => $style] : null,
        ];
    }

    /**
     * @param array<string, mixed> $item
     *
     * @return list<int>
     */
    private static function ids(array $item): array
    {
        $sections = isset($item['tabs']) ? $item['tabs']['sections'] : [$item['section']];

        return array_map(static fn (array $s): int => $s['id'], $sections);
    }
}
