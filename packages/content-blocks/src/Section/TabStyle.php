<?php

declare(strict_types=1);

namespace ContentBlocks\Section;

/**
 * How the tabs of a section group look: a class on the group, the built-in
 * fields an editor fills in, and optionally the template of one tab.
 *
 * @see docs/guide/section-tabs.md#tab-styles
 */
final class TabStyle
{
    /** Built-in fields a style may ask for; the title is always there. */
    public const FIELD_SUBTITLE = 'subtitle';
    public const FIELD_ICON = 'icon';
    public const FIELDS = [self::FIELD_SUBTITLE, self::FIELD_ICON];

    /**
     * @param list<string> $fields   among {@see self::FIELDS}
     * @param string|null  $template a Twig template drawing one tab, given
     *                               `tab`, `section`, `n` and `style`; null
     *                               keeps the core's
     */
    public function __construct(
        public readonly string $name,
        public readonly string $label,
        public readonly string $cssClass = '',
        public readonly array $fields = self::FIELDS,
        public readonly ?string $template = null,
    ) {
        if (preg_match('/^[a-z][a-z0-9_]{0,29}$/', $name) !== 1) {
            throw new \InvalidArgumentException(sprintf('A tab style name is lowercase snake_case, 30 characters at most: "%s".', $name));
        }
        foreach ($fields as $field) {
            if (!\in_array($field, self::FIELDS, true)) {
                throw new \InvalidArgumentException(sprintf('Unknown tab style field "%s", expected one of: %s.', $field, implode(', ', self::FIELDS)));
            }
        }
    }

    public function shows(string $field): bool
    {
        return \in_array($field, $this->fields, true);
    }
}
