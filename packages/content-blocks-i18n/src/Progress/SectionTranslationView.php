<?php

declare(strict_types=1);

namespace ContentBlocks\I18n\Progress;

use ContentBlocks\I18n\Field\TranslatableField;

/**
 * One section tab's title and subtitle in one locale, shaped like a column
 * view so the workbench, the totals and the machine run treat all alike.
 *
 * @see docs/internals/i18n.md#section-tabs-are-translated-beside-the-section
 */
final class SectionTranslationView
{
    public const KIND = 'section';

    /**
     * @param list<TranslatableField> $fields
     */
    public function __construct(
        public readonly int $sectionId,
        public readonly string $label,
        public readonly int $sectionNumber,
        public readonly array $fields,
        public readonly TranslationProgress $progress,
        public readonly string $group = '',
    ) {
    }

    /** Distinct from a block or column id, which live in other sequences. */
    public static function keyOf(int $sectionId): string
    {
        return self::KIND . '-' . $sectionId;
    }

    public function key(): string
    {
        return self::keyOf($this->sectionId);
    }

    public function isEmpty(): bool
    {
        return $this->fields === [];
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'kind' => self::KIND,
            'key' => $this->key(),
            'blockLabel' => $this->label,
            'groupLabel' => $this->group,
            'sectionId' => $this->sectionId,
            'sectionNumber' => $this->sectionNumber,
            'fields' => array_map(static fn (TranslatableField $f): array => $f->toArray(), $this->fields),
            'progress' => $this->progress->toArray(),
        ];
    }
}
