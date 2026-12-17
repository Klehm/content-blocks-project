<?php

declare(strict_types=1);

namespace ContentBlocks\I18n\Storage;

use ContentBlocks\Entity\Block;
use ContentBlocks\Entity\Column;
use ContentBlocks\Entity\Section;
use ContentBlocks\I18n\Entity\ColumnTranslation;
use ContentBlocks\I18n\Entity\SectionTranslation;
use ContentBlocks\I18n\Field\FieldMetadataReader;
use ContentBlocks\I18n\Field\FieldPath;
use ContentBlocks\I18n\Field\MediaPath;
use ContentBlocks\I18n\Field\SourceDigest;
use ContentBlocks\I18n\Field\TranslatableField;
use ContentBlocks\I18n\Locale\TranslationLocales;
use ContentBlocks\Link\LinkReference;
use ContentBlocks\Section\ColumnSettings;
use ContentBlocks\Translation\TranslatableFieldsInterface;

/**
 * The only way a translation value gets written, and therefore the allow-list.
 * Three gates: configured locale, tagged pattern, path exists in the source.
 *
 * @see docs/internals/i18n.md#null-clears-empty-string-stores
 */
final class TranslationWriter
{
    /** Characters per value: well over any real field, short of a DoS. */
    public const MAX_VALUE_LENGTH = 100_000;

    public function __construct(
        private readonly TranslationStore $store,
        private readonly TranslatableFieldsInterface $translatableFields,
        private readonly TranslationLocales $locales,
        private readonly ?FieldMetadataReader $metadata = null,
    ) {
    }

    /**
     * Into the draft, always — translations ride the area's own Publish and
     * Discard.
     *
     * @param array<string, string|null> $values path => text, null to clear
     */
    public function write(Block $block, string $locale, array $values): TranslationWriteResult
    {
        return $this->writeValues($block, $locale, $values, null);
    }

    /**
     * A copy's translations, through the same gates as {@see self::write()},
     * with their digests carried: an outdated one stays outdated.
     *
     * @param array<string, mixed> $values  path => text
     * @param array<string, mixed> $digests path => digest as captured
     */
    public function restore(Block $block, string $locale, array $values, array $digests): TranslationWriteResult
    {
        $clean = [];
        foreach ($values as $path => $value) {
            if (\is_string($value)) {
                $clean[(string) $path] = $value;
            }
        }

        return $this->writeValues($block, $locale, $clean, $digests);
    }

    /**
     * @param array<string, string|null> $values
     * @param array<string, mixed>|null  $digests null: measured now
     */
    private function writeValues(Block $block, string $locale, array $values, ?array $digests): TranslationWriteResult
    {
        if (!$this->locales->isTarget($locale)) {
            return new TranslationWriteResult(rejected: array_fill_keys(array_keys($values), 'unknown_locale'));
        }

        $sourceData = $this->store->sourceDataOf($block);
        $allowed = $this->translatableFields->forBlockType($block->getType(), $sourceData);
        $widgets = $this->metadata?->forBlockType($block->getType(), $sourceData) ?? [];

        $written = [];
        $cleared = [];
        $rejected = [];
        $row = null;

        foreach ($values as $path => $value) {
            $path = (string) $path;

            if (!FieldPath::matchesAny($path, $allowed)) {
                $rejected[$path] = 'not_translatable';

                continue;
            }

            if (!FieldPath::has($sourceData, $path)) {
                $rejected[$path] = 'unknown_path';

                continue;
            }

            $widget = $widgets[FieldPath::patternOf($path)]['widget'] ?? null;

            // A blank file is no translation: it goes back to the source's.
            if ($value !== null && \in_array($widget, TranslatableField::MEDIA_WIDGETS, true)) {
                $value = trim($value) === '' ? null : trim($value);

                if ($value !== null && !MediaPath::isSafe($value)) {
                    $rejected[$path] = 'invalid_media';

                    continue;
                }
            }

            // A blank link is the source's link; a reference must parse.
            if ($value !== null && $widget === TranslatableField::LINK_WIDGET) {
                $value = trim($value) === '' ? null : trim($value);

                if ($value !== null && !self::isLinkValue($value)) {
                    $rejected[$path] = 'invalid_link';

                    continue;
                }
            }

            // Created lazily so a wholly-rejected batch leaves no empty row
            // behind — and so a GET-shaped mistake cannot litter the table.
            $row ??= $this->store->findOrCreate($block, $locale);

            if ($value === null) {
                $row->removeDraftValue($path);
                $cleared[] = $path;

                continue;
            }

            if (mb_strlen($value) > self::MAX_VALUE_LENGTH) {
                $rejected[$path] = 'too_long';

                continue;
            }

            // No digest reads as current, the convention an import follows.
            $digest = $digests === null
                ? SourceDigest::of(FieldPath::read($sourceData, $path))
                : (\is_string($digests[$path] ?? null) ? $digests[$path] : '');

            $row->setDraftValue($path, $value, $digest);
            $written[] = $path;
        }

        return new TranslationWriteResult($written, $cleared, $rejected);
    }

    /**
     * Re-stamps the digest where the translation is still right. Without it,
     * a signal that costs busywork to dismiss is one people learn to ignore.
     *
     * @param list<string> $paths
     */
    public function markUpToDate(Block $block, string $locale, array $paths): TranslationWriteResult
    {
        $row = $this->store->find($block, $locale);

        if ($row === null) {
            return new TranslationWriteResult(rejected: array_fill_keys($paths, 'no_translation'));
        }

        $sourceData = $this->store->sourceDataOf($block);
        $values = $row->getEffectiveValues();

        $written = [];
        $rejected = [];

        foreach ($paths as $path) {
            if (!\array_key_exists($path, $values) || !FieldPath::has($sourceData, $path)) {
                $rejected[$path] = 'no_translation';

                continue;
            }

            $row->setDraftValue($path, $values[$path], SourceDigest::of(FieldPath::read($sourceData, $path)));
            $written[] = $path;
        }

        return new TranslationWriteResult($written, rejected: $rejected);
    }

    /**
     * A column's tab title. The allow-list is the one path it has, and the
     * value obeys the same trim and length as the source label.
     *
     * @param array<string, string|null> $values path => text, null to clear
     */
    public function writeColumn(Column $column, string $locale, array $values): TranslationWriteResult
    {
        if (!$this->locales->isTarget($locale)) {
            return new TranslationWriteResult(rejected: array_fill_keys(array_keys($values), 'unknown_locale'));
        }

        $source = $this->store->columnSourceLabel($column);
        $written = [];
        $cleared = [];
        $rejected = [];
        $row = null;

        foreach ($values as $path => $value) {
            $path = (string) $path;

            if ($path !== ColumnTranslation::LABEL) {
                $rejected[$path] = 'not_translatable';

                continue;
            }

            if ($source === null) {
                $rejected[$path] = 'unknown_path';

                continue;
            }

            $row ??= $this->store->findOrCreateColumn($column, $locale);

            if ($value === null) {
                $row->removeDraftValue($path);
                $cleared[] = $path;

                continue;
            }

            $row->setDraftValue(
                $path,
                trim(mb_substr($value, 0, ColumnSettings::LABEL_MAX_LENGTH)),
                SourceDigest::of($source),
            );
            $written[] = $path;
        }

        return new TranslationWriteResult($written, $cleared, $rejected);
    }

    /**
     * A copied tab title, digest carried as for {@see self::restore()}.
     */
    public function restoreColumn(Column $column, string $locale, mixed $value, mixed $digest): bool
    {
        $source = $this->store->columnSourceLabel($column);
        if (!$this->locales->isTarget($locale) || $source === null || !\is_string($value)) {
            return false;
        }

        $this->store->findOrCreateColumn($column, $locale)->setDraftValue(
            ColumnTranslation::LABEL,
            trim(mb_substr($value, 0, ColumnSettings::LABEL_MAX_LENGTH)),
            \is_string($digest) ? $digest : '',
        );

        return true;
    }

    /** @param list<string> $paths */
    public function markColumnUpToDate(Column $column, string $locale, array $paths): TranslationWriteResult
    {
        $row = $this->store->findColumn($column, $locale);
        $source = $this->store->columnSourceLabel($column);
        $values = $row?->getEffectiveValues() ?? [];
        $written = [];
        $rejected = [];

        foreach ($paths as $path) {
            if ($row === null || $source === null || $path !== ColumnTranslation::LABEL || !\array_key_exists($path, $values)) {
                $rejected[$path] = 'no_translation';

                continue;
            }

            $row->setDraftValue($path, $values[$path], SourceDigest::of($source));
            $written[] = $path;
        }

        return new TranslationWriteResult($written, rejected: $rejected);
    }

    /**
     * A section's tab title and subtitle. The allow-list is the paths the
     * section has a source text for: a missing subtitle is nothing to say.
     *
     * @param array<string, string|null> $values path => text, null to clear
     */
    public function writeSection(Section $section, string $locale, array $values): TranslationWriteResult
    {
        if (!$this->locales->isTarget($locale)) {
            return new TranslationWriteResult(rejected: array_fill_keys(array_keys($values), 'unknown_locale'));
        }

        $sources = $this->store->sectionSourceTexts($section);
        $written = [];
        $cleared = [];
        $rejected = [];
        $row = null;

        foreach ($values as $path => $value) {
            $path = (string) $path;

            if (!\in_array($path, SectionTranslation::PATHS, true)) {
                $rejected[$path] = 'not_translatable';

                continue;
            }

            if (!isset($sources[$path])) {
                $rejected[$path] = 'unknown_path';

                continue;
            }

            $row ??= $this->store->findOrCreateSection($section, $locale);

            if ($value === null) {
                $row->removeDraftValue($path);
                $cleared[] = $path;

                continue;
            }

            $row->setDraftValue(
                $path,
                trim(mb_substr($value, 0, SectionTranslation::MAX_LENGTH)),
                SourceDigest::of($sources[$path]),
            );
            $written[] = $path;
        }

        return new TranslationWriteResult($written, $cleared, $rejected);
    }

    /**
     * A copied tab text, digest carried as for {@see self::restore()}.
     */
    public function restoreSection(Section $section, string $locale, string $path, mixed $value, mixed $digest): bool
    {
        $sources = $this->store->sectionSourceTexts($section);
        if (!$this->locales->isTarget($locale) || !isset($sources[$path]) || !\is_string($value)) {
            return false;
        }

        $this->store->findOrCreateSection($section, $locale)->setDraftValue(
            $path,
            trim(mb_substr($value, 0, SectionTranslation::MAX_LENGTH)),
            \is_string($digest) ? $digest : '',
        );

        return true;
    }

    /** @param list<string> $paths */
    public function markSectionUpToDate(Section $section, string $locale, array $paths): TranslationWriteResult
    {
        $row = $this->store->findSection($section, $locale);
        $sources = $this->store->sectionSourceTexts($section);
        $values = $row?->getEffectiveValues() ?? [];
        $written = [];
        $rejected = [];

        foreach ($paths as $path) {
            if ($row === null || !isset($sources[$path]) || !\array_key_exists($path, $values)) {
                $rejected[$path] = 'no_translation';

                continue;
            }

            $row->setDraftValue($path, $values[$path], SourceDigest::of($sources[$path]));
            $written[] = $path;
        }

        return new TranslationWriteResult($written, rejected: $rejected);
    }

    /**
     * Empties the draft payload rather than deleting the row, so Discard can
     * still bring it back like any other unpublished change.
     */
    public function clear(Block $block, string $locale): void
    {
        $this->store->find($block, $locale)?->setDraftPayload([], []);
    }

    /** A typed URL is left to the view's guard, as the source's is. */
    private static function isLinkValue(string $value): bool
    {
        if (!class_exists(LinkReference::class) || !str_starts_with($value, 'cb-link:')) {
            return true;
        }

        return LinkReference::parse($value) !== null;
    }
}
