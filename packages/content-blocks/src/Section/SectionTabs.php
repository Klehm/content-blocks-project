<?php

declare(strict_types=1);

namespace ContentBlocks\Section;

use ContentBlocks\Entity\Section;

/**
 * Sections shown as tabs: consecutive sections with `tab` on make one group,
 * each section a panel. Read at render time, never written on a move.
 *
 * @see docs/internals/rendering.md#section-tabs
 */
final class SectionTabs
{
    public const SETTING = 'tab';
    public const TITLE = 'tabTitle';
    public const SUBTITLE = 'tabSubtitle';
    public const ICON = 'tabIcon';
    /** Starts a new group right after another one. */
    public const NEW_GROUP = 'tabNewGroup';
    /** The group's {@see TabStyle}, read off its first tab. */
    public const STYLE = 'tabStyle';

    public const KEYS = [self::SETTING, self::TITLE, self::SUBTITLE, self::ICON, self::NEW_GROUP, self::STYLE];

    /** As many as the CSS rules written out in layout.css. */
    public const MAX_TABS = 20;

    /**
     * The tab a section shows as, or null when it is not one.
     *
     * @param array<string, mixed> $settings
     *
     * @return array{
     *     title: ?string,
     *     subtitle: ?string,
     *     icon: ?string,
     *     newGroup: bool,
     *     style: ?string,
     *     settings: array<string, mixed>,
     * }|null
     */
    public static function fromSettings(array $settings): ?array
    {
        if (($settings[self::SETTING] ?? false) !== true) {
            return null;
        }

        return [
            'title' => self::text($settings[self::TITLE] ?? null),
            'subtitle' => self::text($settings[self::SUBTITLE] ?? null),
            'icon' => self::text($settings[self::ICON] ?? null),
            'newGroup' => ($settings[self::NEW_GROUP] ?? false) === true,
            'style' => self::text($settings[self::STYLE] ?? null),
            // For a host's own tab fields, read by its tab template.
            'settings' => $settings,
        ];
    }

    /**
     * Sections in page order, as items: `{section}` or `{tabs: {id, sections,
     * open}}`. A deleted section neither starts nor ends a group.
     *
     * @param list<array<string, mixed>> $sections each with `id`, `deleted`
     *                                             and `tab`
     *
     * @return list<array<string, mixed>>
     */
    public static function group(array $sections): array
    {
        /** @var list<list<array<string, mixed>>> $runs */
        $runs = [];
        /** @var list<bool> $isGroup */
        $isGroup = [];
        foreach ($sections as $section) {
            $tab = $section['tab'] ?? null;
            $last = \count($runs) - 1;
            $open = $last >= 0 && $isGroup[$last] && \count($runs[$last]) < self::MAX_TABS;
            $joins = $section['deleted'] === true
                || (\is_array($tab) && ($tab['newGroup'] ?? false) !== true);
            if ($open && $joins) {
                $runs[$last][] = $section;
                continue;
            }
            $runs[] = [$section];
            $isGroup[] = \is_array($tab) && $section['deleted'] !== true;
        }

        $items = [];
        foreach ($runs as $i => $run) {
            $items[] = $isGroup[$i]
                ? ['tabs' => ['id' => (string) $run[0]['id'], 'sections' => $run, 'open' => self::firstLive($run)]]
                : ['section' => $run[0]];
        }

        return $items;
    }

    /**
     * The group a section belongs to among live sections in draft order, as
     * its first tab's id and style; null when it is not in one.
     *
     * @param list<array<string, mixed>> $sections each with `id`, `deleted`
     *                                             and `tab`
     *
     * @return array{first: int, style: ?string}|null
     */
    public static function groupOf(array $sections, int $id): ?array
    {
        foreach (self::group($sections) as $item) {
            $members = $item['tabs']['sections'] ?? [];
            foreach ($members as $member) {
                if ($member['id'] === $id) {
                    return [
                        'first' => (int) $members[0]['id'],
                        'style' => $members[0]['tab']['style'] ?? null,
                    ];
                }
            }
        }

        return null;
    }

    /**
     * A copied tab joins the group it lands next to: duplicate, paste and a
     * section template drop the copy's NEW_GROUP. Restores keep theirs.
     */
    public static function joinNeighbours(Section $copy): void
    {
        $settings = $copy->getDraftSettings();
        if ($settings === null || !\array_key_exists(self::NEW_GROUP, $settings)) {
            return;
        }
        unset($settings[self::NEW_GROUP]);
        $copy->setDraftSettings($settings);
    }

    /** @param list<array<string, mixed>> $sections */
    private static function firstLive(array $sections): ?int
    {
        foreach ($sections as $i => $section) {
            if ($section['deleted'] !== true) {
                return $i;
            }
        }

        return null;
    }

    private static function text(mixed $value): ?string
    {
        return \is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
