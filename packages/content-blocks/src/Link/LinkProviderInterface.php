<?php

declare(strict_types=1);

namespace ContentBlocks\Link;

use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * The host's link targets: what the field suggests, and the URL a stored
 * reference points at. Autoconfigured; tag `content_blocks.link_provider`.
 *
 * @see docs/guide/links.md
 */
interface LinkProviderInterface
{
    /** The provider part of a token: `[a-z0-9_]+`, unique. */
    public function getKey(): string;

    /** The heading of this provider's suggestions in the picker. */
    public function getLabel(): string|TranslatableInterface;

    /**
     * @param string $query what the editor typed, '' on an empty field
     *
     * @return list<LinkSuggestion> at most $limit
     */
    public function search(string $query, LinkContext $context, int $limit): array;

    /**
     * One call for every id a page links to. An id missing from the result,
     * or mapped to null, does not resolve: the link is not rendered.
     *
     * @param list<string> $ids
     *
     * @return array<array-key, ResolvedLink|null> keyed by id
     */
    public function resolveMany(array $ids, LinkContext $context): array;
}
