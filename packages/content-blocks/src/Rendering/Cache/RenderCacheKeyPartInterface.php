<?php

declare(strict_types=1);

namespace ContentBlocks\Rendering\Cache;

use ContentBlocks\Entity\ContentArea;
use ContentBlocks\Rendering\RenderContext;

/**
 * What else the public render of an area varies on, for the render cache key:
 * a currency, a customer group. Autoconfigured.
 *
 * @see docs/guide/caching.md#what-else-the-render-varies-on
 */
interface RenderCacheKeyPartInterface
{
    /** Read per call: the service answers every request of a worker. */
    public function keyPart(ContentArea $area, RenderContext $context): string;
}
