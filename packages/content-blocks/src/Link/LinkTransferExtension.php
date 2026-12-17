<?php

declare(strict_types=1);

namespace ContentBlocks\Link;

use ContentBlocks\Entity\ContentArea;
use ContentBlocks\Rendering\RenderMode;
use ContentBlocks\Transfer\AssetRewriter;
use ContentBlocks\Transfer\AssetTokenizer;
use ContentBlocks\Transfer\ContentAreaTransferExtensionInterface;

/**
 * Carries the URL and label of every reference an export holds, so an id the
 * importing site does not know becomes the URL it had, not a lost link.
 *
 * @internal
 *
 * @see docs/internals/links.md#export-between-environments
 */
final class LinkTransferExtension implements ContentAreaTransferExtensionInterface
{
    public function __construct(private readonly LinkResolver $resolver)
    {
    }

    public function key(): string
    {
        return 'content-blocks/links';
    }

    public function export(ContentArea $area, array $blocks, AssetTokenizer $assets): array
    {
        $references = [];
        foreach ($blocks as $block) {
            foreach (LinkTokens::collect($block->getDraftData() ?? $block->getPublishedData() ?? []) as $ref) {
                $references[$ref->key()] = $ref;
            }
        }
        if ($references === []) {
            return [];
        }

        $targets = [];
        $context = new LinkContext(RenderMode::PREVIEW, null, $area);
        foreach ($this->resolver->resolve(array_values($references), $context) as $key => $link) {
            if ($link !== null && $link->url !== '') {
                $targets[$key] = ['url' => $link->url, 'label' => $link->label];
            }
        }
        ksort($targets);

        return $targets === [] ? [] : ['targets' => $targets];
    }

    public function import(ContentArea $area, array $blocks, array $fragment, AssetRewriter $assets): void
    {
        $carried = $this->carried($fragment['targets'] ?? null);
        if ($carried === []) {
            return;
        }

        $found = [];
        $references = [];
        foreach ($blocks as $ref => $block) {
            foreach (LinkTokens::collect($block->getDraftData() ?? []) as $reference) {
                if (isset($carried[$reference->key()])) {
                    $found[$ref][$reference->key()] = true;
                    $references[$reference->key()] = $reference;
                }
            }
        }
        if ($references === []) {
            return;
        }

        // An id this site resolves is trusted: it is the same site, or ids
        // that were chosen stable. Only the unknown ones fall back.
        $context = new LinkContext(RenderMode::PREVIEW, null, $area);
        $here = $this->resolver->resolve(array_values($references), $context);
        $fallback = [];
        foreach ($references as $key => $reference) {
            if (($here[$key] ?? null) === null) {
                $fallback[$key] = $carried[$key];
            }
        }

        foreach ($found as $ref => $keys) {
            if (array_intersect_key($keys, $fallback) === []) {
                continue;
            }
            $block = $blocks[$ref];
            $block->setDraftData(LinkTokens::replace(
                $block->getDraftData() ?? [],
                static fn (LinkReference $r): string => isset($fallback[$r->key()])
                    ? $r->url($fallback[$r->key()])
                    : $r->token(),
            ));
        }
    }

    /**
     * Fragment input is untrusted: only `key => {url: string}` pairs whose URL
     * a link may carry survive.
     *
     * @return array<string, string> reference key => URL
     */
    private function carried(mixed $targets): array
    {
        if (!\is_array($targets)) {
            return [];
        }

        $carried = [];
        foreach ($targets as $key => $target) {
            $url = \is_array($target) ? ($target['url'] ?? null) : null;
            if (\is_string($key) && \is_string($url) && self::isSafe($url)) {
                $carried[$key] = $url;
            }
        }

        return $carried;
    }

    private static function isSafe(string $url): bool
    {
        $scheme = preg_match('~^([a-z][a-z0-9+.-]*):~i', $url, $m) === 1 ? strtolower($m[1]) : null;

        return $url !== '' && ($scheme === null || \in_array($scheme, ['http', 'https', 'mailto', 'tel'], true));
    }
}
