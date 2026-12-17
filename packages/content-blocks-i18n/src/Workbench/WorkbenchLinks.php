<?php

declare(strict_types=1);

namespace ContentBlocks\I18n\Workbench;

use ContentBlocks\Entity\ContentArea;
use ContentBlocks\Link\LinkContext;
use ContentBlocks\Link\LinkProviderRegistry;
use ContentBlocks\Link\LinkReference;
use ContentBlocks\Link\LinkResolver;
use ContentBlocks\Rendering\RenderMode;

/**
 * What a link row of the workbench shows: each reference as the page it names,
 * resolved in the target language, one batch for the whole page.
 *
 * @internal
 *
 * @see docs/internals/i18n.md#link-fields
 */
final class WorkbenchLinks
{
    public function __construct(
        private readonly ?LinkResolver $resolver = null,
        private readonly ?LinkProviderRegistry $providers = null,
    ) {
    }

    /** Whether a link row may offer the host's pages. */
    public function isEnabled(): bool
    {
        return $this->providers !== null && !$this->providers->isEmpty();
    }

    /**
     * Adds `linkSource` / `linkValue` to every link field.
     *
     * @param list<array<string, mixed>> $blocks the views' toArray()
     *
     * @return list<array<string, mixed>>
     */
    public function decorate(array $blocks, ContentArea $area, string $locale): array
    {
        if ($this->resolver === null) {
            return $blocks;
        }

        $references = [];
        foreach ($blocks as $block) {
            foreach ($this->linkFields($block) as $field) {
                foreach ([$field['source'] ?? null, $field['value'] ?? null] as $value) {
                    $reference = \is_string($value) ? LinkReference::parse($value) : null;
                    if ($reference !== null) {
                        $references[$reference->key()] = $reference;
                    }
                }
            }
        }

        $context = new LinkContext(RenderMode::PREVIEW, $locale, $area);
        $resolved = $references === []
            ? []
            : $this->resolver->resolve(array_values($references), $context);

        foreach ($blocks as $b => $block) {
            foreach ($this->linkFields($block) as $f => $field) {
                $blocks[$b]['fields'][$f]['linkSource'] = self::describe($field['source'] ?? null, $resolved);
                $blocks[$b]['fields'][$f]['linkValue'] = self::describe($field['value'] ?? null, $resolved);
            }
        }

        return $blocks;
    }

    /**
     * @param array<string, mixed> $block
     *
     * @return array<int|string, array<string, mixed>>
     */
    private function linkFields(array $block): array
    {
        $fields = \is_array($block['fields'] ?? null) ? $block['fields'] : [];

        return array_filter(
            $fields,
            static fn (mixed $field): bool => \is_array($field) && ($field['link'] ?? false) === true,
        );
    }

    /**
     * @param array<string, \ContentBlocks\Link\ResolvedLink|null> $resolved
     *
     * @return array{label: string, url: string|null, broken: bool}|null
     */
    private static function describe(mixed $value, array $resolved): ?array
    {
        $reference = \is_string($value) ? LinkReference::parse($value) : null;
        if ($reference === null) {
            return null;
        }
        $link = $resolved[$reference->key()] ?? null;

        return [
            'label' => $link->label ?? $reference->id,
            'url' => $link !== null ? $reference->url($link->url) : null,
            'broken' => $link === null,
        ];
    }
}
