<?php

declare(strict_types=1);

namespace ContentBlocks\Link;

/**
 * One entry of the picker: the id stored in the token, what the editor reads.
 */
final class LinkSuggestion
{
    public function __construct(
        public readonly string $id,
        public readonly string $label,
        /** Shown under the label: the current URL, a breadcrumb. */
        public readonly ?string $hint = null,
    ) {
    }
}
