<?php

declare(strict_types=1);

namespace ContentBlocks\Tests\Link;

use ContentBlocks\Link\LinkContext;
use ContentBlocks\Link\LinkProviderInterface;
use ContentBlocks\Link\LinkSuggestion;
use ContentBlocks\Link\ResolvedLink;

/**
 * Pages by id, `/{locale}/{slug}`; records every call it gets.
 */
final class FakeLinkProvider implements LinkProviderInterface
{
    /** @var list<list<string>> */
    public array $resolveCalls = [];

    /** @var list<LinkContext> */
    public array $contexts = [];

    public bool $throws = false;

    /**
     * @param array<string, string> $pages id → slug
     * @param list<string> $cacheTags
     */
    public function __construct(
        private readonly string $key = 'page',
        public array $pages = ['1' => 'home', '42' => 'about'],
        private readonly array $cacheTags = [],
    ) {
    }

    public function getKey(): string
    {
        return $this->key;
    }

    public function getLabel(): string
    {
        return 'Pages';
    }

    public function search(string $query, LinkContext $context, int $limit): array
    {
        if ($this->throws) {
            throw new \RuntimeException('search down');
        }
        $suggestions = [];
        foreach ($this->pages as $id => $slug) {
            if ($query === '' || str_contains($slug, $query)) {
                $suggestions[] = new LinkSuggestion((string) $id, ucfirst($slug), '/' . $slug);
            }
        }

        return \array_slice($suggestions, 0, $limit);
    }

    public function resolveMany(array $ids, LinkContext $context): array
    {
        $this->resolveCalls[] = $ids;
        $this->contexts[] = $context;
        if ($this->throws) {
            throw new \RuntimeException('resolve down');
        }
        $links = [];
        foreach ($ids as $id) {
            if (isset($this->pages[$id])) {
                $prefix = $context->locale !== null ? '/' . $context->locale : '';
                $links[$id] = new ResolvedLink($prefix . '/' . $this->pages[$id], ucfirst($this->pages[$id]), $this->cacheTags);
            }
        }

        return $links;
    }
}
