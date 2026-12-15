<?php

declare(strict_types=1);

namespace App\ContentBlocks\Block;

use App\Entity\Page;
use ContentBlocks\Entity\Block;
use ContentBlocks\Rendering\BlockDataResolverInterface;
use ContentBlocks\Rendering\Cache\RenderCacheTags;
use ContentBlocks\Rendering\RenderContext;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Gives a page teaser the page it shows, and tags the cached render with that
 * page's area: publishing it renders the teaser again.
 */
final class PageTeaserResolver implements BlockDataResolverInterface
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly RenderCacheTags $cacheTags,
    ) {
    }

    public function resolve(Block $block, RenderContext $context, array $data): array
    {
        $id = $data['pageId'] ?? null;
        if ($block->getType() !== PageTeaserBlock::TYPE || !is_numeric($id)) {
            return $data;
        }

        $page = $this->em->find(Page::class, (int) $id);
        $area = $page?->getContentArea();
        if ($page === null || $area === null) {
            return $data;
        }
        $this->cacheTags->add(RenderCacheTags::area($area));

        return ['title' => $page->getTitle(), 'revision' => $area->getPublishedRevision()] + $data;
    }
}
