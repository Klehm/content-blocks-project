<?php

declare(strict_types=1);

namespace ContentBlocks\Link;

use ContentBlocks\Entity\ContentArea;
use ContentBlocks\Rendering\RenderMode;

/**
 * What a provider is asked in: the mode (an unpublished page may resolve in
 * PREVIEW only), the locale, and the page doing the linking when known.
 */
final class LinkContext
{
    public function __construct(
        public readonly RenderMode $mode = RenderMode::PUBLIC,
        public readonly ?string $locale = null,
        /** For a search to scope on; a resolution must not depend on it. */
        public readonly ?ContentArea $area = null,
    ) {
    }
}
