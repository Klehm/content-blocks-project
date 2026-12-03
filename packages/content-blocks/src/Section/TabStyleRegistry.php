<?php

declare(strict_types=1);

namespace ContentBlocks\Section;

/**
 * Every tab style, in offer order: the built-in ones, then
 * `content_blocks.section.tab_styles`, then the providers.
 *
 * @see docs/guide/section-tabs.md#tab-styles
 */
final class TabStyleRegistry
{
    /**
     * @param iterable<TabStyleProviderInterface> $providers
     * @param array<string, array{
     *     enabled?: bool,
     *     label?: ?string,
     *     css_class?: ?string,
     *     fields?: ?list<string>,
     *     template?: ?string,
     * }> $config keyed by name; `enabled: false` removes a style
     */
    public function __construct(
        private readonly iterable $providers = [],
        private readonly array $config = [],
    ) {
    }

    /** @return array<string, TabStyle> */
    public function all(): array
    {
        $styles = [];
        foreach (self::builtIn() as $style) {
            $styles[$style->name] = $style;
        }
        foreach ($this->config as $name => $entry) {
            $name = (string) $name;
            if (($entry['enabled'] ?? true) === false) {
                unset($styles[$name]);
                continue;
            }
            $base = $styles[$name] ?? null;
            $styles[$name] = new TabStyle(
                $name,
                $entry['label'] ?? $base->label ?? $name,
                $entry['css_class'] ?? $base->cssClass ?? '',
                $entry['fields'] ?? $base->fields ?? TabStyle::FIELDS,
                $entry['template'] ?? $base?->template,
            );
        }
        foreach ($this->providers as $provider) {
            foreach ($provider->getTabStyles() as $style) {
                $styles[$style->name] = $style;
            }
        }

        // The tag survives every removal: something must draw a group.
        $first = self::builtIn()[0];

        return $styles !== [] ? $styles : [$first->name => $first];
    }

    /** The style of a group: the named one, else the first offered. */
    public function resolve(?string $name): TabStyle
    {
        $styles = $this->all();

        return ($name !== null ? $styles[$name] ?? null : null) ?? $styles[array_key_first($styles)];
    }

    /** @return array<string, string> label => name */
    public function choices(): array
    {
        $out = [];
        foreach ($this->all() as $style) {
            $out[$style->label] = $style->name;
        }

        return $out;
    }

    /**
     * Names of the styles asking for a built-in field.
     *
     * @return list<string>
     */
    public function namesShowing(string $field): array
    {
        return array_values(array_map(
            static fn (TabStyle $style): string => $style->name,
            array_filter($this->all(), static fn (TabStyle $style): bool => $style->shows($field)),
        ));
    }

    /** @return list<TabStyle> */
    public static function builtIn(): array
    {
        return [
            new TabStyle('underline', 'cb.section.tab_style.underline'),
            new TabStyle('pills', 'cb.section.tab_style.pills', '', [TabStyle::FIELD_ICON]),
            new TabStyle('cards', 'cb.section.tab_style.cards'),
        ];
    }
}
