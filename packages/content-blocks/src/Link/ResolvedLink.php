<?php

declare(strict_types=1);

namespace ContentBlocks\Link;

/**
 * Where a reference points now, in the locale it was asked for.
 */
final class ResolvedLink
{
    /**
     * @param list<string> $cacheTags render cache tags the URL depends on, on
     *      top of the one {@see LinkCacheTags::for()} adds for every link
     */
    public function __construct(
        public readonly string $url,
        public readonly ?string $label = null,
        public readonly array $cacheTags = [],
    ) {
    }
}
