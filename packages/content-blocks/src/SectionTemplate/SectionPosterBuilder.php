<?php

declare(strict_types=1);

namespace ContentBlocks\SectionTemplate;

use ContentBlocks\BlockType\BlockPreviewHint;
use ContentBlocks\BlockType\BlockPreviewHintInterface;
use ContentBlocks\BlockType\BlockTypeRegistry;
use ContentBlocks\Palette\ColorPaletteRegistry;
use ContentBlocks\Palette\ColorTone;
use ContentBlocks\Section\SectionStyleRegistry;
use ContentBlocks\Section\SectionTabs;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Turns a stored template payload into the structural spec the library picker
 * draws as a thumbnail. `cb-builder#_buildTemplatePoster` is the other end.
 *
 * @see docs/internals/section-templates.md#why-the-poster-is-a-spec
 */
final class SectionPosterBuilder
{
    /**
     * Tiles per column before the rest folds into a "+N" chip.
     *
     * @see docs/internals/section-templates.md#two-caps
     */
    private const MAX_TILES_PER_COLUMN = 6;

    /** Fallback weight when a column carries no usable `col-N` preset. */
    private const FULL_WIDTH = 12;

    public function __construct(
        private readonly BlockTypeRegistry $blockTypeRegistry,
        private readonly TranslatorInterface $translator,
        private readonly SectionStyleRegistry $styleRegistry,
        private readonly ColorPaletteRegistry $palette = new ColorPaletteRegistry(),
    ) {
    }

    /**
     * Null when the payload holds no column structure to draw; callers then
     * render the card without a thumbnail rather than an empty frame.
     *
     * @param array<string, mixed> $payload a serializer snapshot
     *
     * @return array{
     *     layout: string,
     *     columns: list<array{
     *         width: int,
     *         tiles: list<array<string, mixed>>,
     *         more: int,
     *     }>,
     *     tab?: array{title: string},
     * }|null
     */
    public function build(array $payload): ?array
    {
        $rawColumns = $payload['columns'] ?? null;
        if (!is_array($rawColumns) || $rawColumns === []) {
            return null;
        }

        $columns = [];
        foreach ($rawColumns as $rawColumn) {
            if (!is_array($rawColumn)) {
                continue;
            }
            $columns[] = $this->buildColumn($rawColumn);
        }

        if ($columns === []) {
            return null;
        }

        $layout = $payload['layout'] ?? '';
        $background = $this->sectionBackground($payload['settings'] ?? null);

        $poster = [
            'layout' => is_string($layout) ? $layout : '',
            'columns' => $columns,
            'background' => $background,
            // Decided here rather than in CSS: only PHP has the resolved
            // colour. See section-templates.md#what-the-poster-decides-in-php
            'dark' => $background !== null && ColorTone::isDark($background),
        ];

        $tab = $this->tabTitle($payload['settings'] ?? null);
        if ($tab !== null) {
            $poster['tab'] = ['title' => $tab];
        }

        return $poster;
    }

    /** A tab's own title, or the numbered one its group would show. */
    private function tabTitle(mixed $settings): ?string
    {
        $tab = is_array($settings) ? SectionTabs::fromSettings($settings) : null;
        if ($tab === null) {
            return null;
        }

        $title = $tab['title'];
        if ($title !== null && $title !== '') {
            return mb_substr($title, 0, 60);
        }

        return $this->translator->trans('cb.section.group_tabs.untitled', ['%n%' => 1], 'content_blocks');
    }

    /**
     * Background the section actually renders with — its own, or the one its
     * style preset brings, merged the way {@see BlockRenderer} merges them.
     *
     * @see docs/internals/section-templates.md#what-the-poster-decides-in-php
     */
    private function sectionBackground(mixed $settings): ?string
    {
        if (!is_array($settings)) {
            return null;
        }

        $styleName = $settings['styleName'] ?? null;
        if (is_string($styleName) && $styleName !== '') {
            $preset = $this->styleRegistry->get($styleName)->settings ?? [];
            if ($preset !== []) {
                $settings = array_replace_recursive($preset, $settings);
            }
        }

        return $this->hexOrNull($settings['styling']['backgroundColor'] ?? null);
    }

    /**
     * The colour's swatch: the poster is painted in the builder, where the
     * host's variables are not defined.
     */
    private function hexOrNull(mixed $value): ?string
    {
        $swatch = $this->palette->swatch($value);

        return $swatch === null ? null : strtolower($swatch);
    }

    /**
     * @param array<string, mixed> $rawColumn
     *
     * @return array{width: int, tiles: list<array<string, mixed>>, more: int}
     */
    private function buildColumn(array $rawColumn): array
    {
        $rawBlocks = $rawColumn['blocks'] ?? [];
        $rawBlocks = is_array($rawBlocks) ? array_values(array_filter($rawBlocks, 'is_array')) : [];

        $tiles = [];
        foreach (\array_slice($rawBlocks, 0, self::MAX_TILES_PER_COLUMN) as $rawBlock) {
            $tiles[] = $this->buildTile($rawBlock);
        }

        return [
            'width' => $this->widthOf($rawColumn['preset'] ?? null),
            'tiles' => $tiles,
            'more' => max(0, \count($rawBlocks) - self::MAX_TILES_PER_COLUMN),
        ];
    }

    /**
     * @param array<string, mixed> $rawBlock
     *
     * @return array<string, mixed>
     */
    private function buildTile(array $rawBlock): array
    {
        $type = $rawBlock['type'] ?? null;
        $type = is_string($type) ? $type : '';
        $data = $rawBlock['data'] ?? [];
        $data = is_array($data) ? $data : [];

        // An unregistered type still earns a tile: seeing *where* the holes
        // are beats a thumbnail that silently omits them.
        if ($type === '' || !$this->blockTypeRegistry->has($type)) {
            return [
                'type' => $type,
                'label' => $type !== '' ? $type : '?',
                'kind' => BlockPreviewHint::KIND_GENERIC,
                'text' => null,
                'image' => null,
                'missing' => true,
                'background' => null,
                'backgroundDark' => false,
            ];
        }

        $blockType = $this->blockTypeRegistry->get($type);
        $hint = null;
        if ($blockType instanceof BlockPreviewHintInterface) {
            // A hint reads stored data of unknown age. One badly-shaped row
            // must cost that tile its detail, never the whole library.
            try {
                $hint = $blockType->previewHint($data);
            } catch (\Throwable) {
                $hint = null;
            }
        }
        $hint ??= BlockPreviewHint::generic();

        return [
            'type' => $type,
            'label' => $this->labelOf($blockType->getLabel()),
            'kind' => $hint->kind,
            'text' => $hint->text,
            'image' => $this->safeImage($hint->image),
            'missing' => false,
            // No hint involved: `styling` is the core sub-form, not something
            // a block type defines. Blocks own their fields; this one is ours.
            'background' => $background = $this->hexOrNull($data['styling']['backgroundColor'] ?? null),
            // A tile cannot inherit the section's answer — a red card on a
            // cream section is a dark ground inside a light one.
            'backgroundDark' => $background !== null && ColorTone::isDark($background),
        ];
    }

    /**
     * `col-4` → 4, so the poster's columns keep the proportions of the real
     * section instead of splitting evenly.
     */
    private function widthOf(mixed $preset): int
    {
        if (is_string($preset) && preg_match('/^col-(\d{1,2})$/', $preset, $m) === 1) {
            $width = (int) $m[1];
            if ($width >= 1 && $width <= self::FULL_WIDTH) {
                return $width;
            }
        }

        return self::FULL_WIDTH;
    }

    private function labelOf(string|TranslatableInterface $label): string
    {
        return $label instanceof TranslatableInterface
            ? $label->trans($this->translator)
            : $this->translator->trans($label);
    }

    /**
     * Only same-origin paths and http(s) URLs reach an `<img src>` — this
     * value goes straight into the admin DOM.
     *
     * @see docs/internals/section-templates.md#what-the-poster-decides-in-php
     */
    private function safeImage(?string $src): ?string
    {
        if ($src === null) {
            return null;
        }

        if (str_starts_with($src, '/') && !str_starts_with($src, '//')) {
            return $src;
        }

        $scheme = strtolower((string) parse_url($src, PHP_URL_SCHEME));

        return in_array($scheme, ['http', 'https'], true) ? $src : null;
    }
}
