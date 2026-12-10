<?php

declare(strict_types=1);

namespace ContentBlocks\Rendering\Cache;

use ContentBlocks\Event\AfterContentAreaPublishEvent;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\TagAwareCacheInterface;

/**
 * Drops an area's cached renders once it is published. The new revision is
 * already a new key: this only frees what the old one held.
 *
 * @internal enabled with the render cache
 */
final class RenderCacheInvalidator
{
    public function __construct(private readonly CacheInterface $pool)
    {
    }

    public function __invoke(AfterContentAreaPublishEvent $event): void
    {
        if ($this->pool instanceof TagAwareCacheInterface && $event->area->getId() !== null) {
            $this->pool->invalidateTags([CachingBlockRenderer::tag($event->area)]);
        }
    }
}
