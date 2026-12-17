<?php

declare(strict_types=1);

namespace App\ContentBlocks\Link;

use App\Entity\Page;
use ContentBlocks\Link\LinkCacheTags;
use ContentBlocks\Rendering\Cache\RenderCacheTags;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\Event\PreUpdateEventArgs;
use Doctrine\ORM\Events;
use Symfony\Contracts\Service\ResetInterface;

/**
 * A renamed slug frees every cached page linking to it: the one line a host
 * owes the render cache. See docs/guide/links.md#the-render-cache
 */
#[AsDoctrineListener(event: Events::preUpdate)]
#[AsDoctrineListener(event: Events::postFlush)]
final class PageSlugCacheListener implements ResetInterface
{
    /** @var array<int, true> */
    private array $renamed = [];

    public function __construct(private readonly RenderCacheTags $cacheTags)
    {
    }

    public function preUpdate(PreUpdateEventArgs $args): void
    {
        $page = $args->getObject();
        if ($page instanceof Page && $page->getId() !== null && $args->hasChangedField('slug')) {
            $this->renamed[$page->getId()] = true;
        }
    }

    // After the commit, or a request in between would cache the old URL again.
    public function postFlush(PostFlushEventArgs $args): void
    {
        $tags = array_map(
            static fn (int $id): string => LinkCacheTags::for('page', $id),
            array_keys($this->renamed),
        );
        $this->renamed = [];
        if ($tags !== []) {
            $this->cacheTags->invalidate(...$tags);
        }
    }

    public function reset(): void
    {
        $this->renamed = [];
    }
}
