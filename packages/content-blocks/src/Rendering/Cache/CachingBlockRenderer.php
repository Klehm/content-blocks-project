<?php

declare(strict_types=1);

namespace ContentBlocks\Rendering\Cache;

use ContentBlocks\BlockType\BlockTypeRegistry;
use ContentBlocks\BlockType\UncachedBlockInterface;
use ContentBlocks\Entity\Block;
use ContentBlocks\Entity\ContentArea;
use ContentBlocks\Entity\Section;
use ContentBlocks\Rendering\AreaBlocks;
use ContentBlocks\Rendering\AreaBlocksInterface;
use ContentBlocks\Rendering\BlockRenderer;
use ContentBlocks\Rendering\BlockRendererInterface;
use ContentBlocks\Rendering\RenderContext;
use ContentBlocks\Rendering\RenderMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\Cache\TagAwareCacheInterface;

/**
 * Serves the public render of an area from a cache keyed on its published
 * revision; an uncached block is rendered again on every request.
 *
 * @see docs/internals/rendering.md#the-render-cache
 *
 * @internal enabled by `content_blocks.render_cache`
 */
final class CachingBlockRenderer implements BlockRendererInterface
{
    private const OPEN = '<!--cb-uncached:';
    private const HOLE = '~<!--cb-uncached:(\d+)-->(.*?)<!--/cb-uncached-->~s';

    /**
     * @param iterable<RenderCacheKeyPartInterface> $keyParts
     */
    public function __construct(
        private readonly BlockRendererInterface $inner,
        private readonly BlockRenderer $views,
        private readonly CacheInterface $pool,
        private readonly EntityManagerInterface $em,
        private readonly BlockTypeRegistry $blockTypes,
        private readonly RequestStack $requestStack,
        private readonly iterable $keyParts = [],
        private readonly string $build = '',
        private readonly ?int $ttl = null,
        ?AreaBlocksInterface $areaBlocks = null,
        private readonly bool $enabled = true,
        ?\Closure $loadBlocks = null,
        ?RenderCacheTags $tags = null,
    ) {
        $this->areaBlocks = $areaBlocks ?? new AreaBlocks();
        $this->loadBlocks = $loadBlocks ?? $this->fetchBlocks(...);
        $this->tags = $tags ?? new RenderCacheTags();
    }

    private readonly AreaBlocksInterface $areaBlocks;

    private readonly RenderCacheTags $tags;

    /** @var \Closure(list<int>): list<Block> */
    private readonly \Closure $loadBlocks;

    /** Kept for hosts that called it: RenderCacheTags::area() is the API. */
    public static function tag(ContentArea|int $area): string
    {
        return RenderCacheTags::area($area);
    }

    public function render(ContentArea $area, ?RenderContext $context = null): string
    {
        $context ??= new RenderContext();
        $mode = $context->mode ?? $this->inner->resolveMode($area);
        if (!$this->enabled || $mode !== RenderMode::PUBLIC || $area->getId() === null || $area->getPublishedAt() === null) {
            return $this->inner->render($area, $context);
        }
        $context = $context->withMode(RenderMode::PUBLIC);

        $fresh = null;
        /** @var array{html: string, holes: list<int>} $entry */
        $entry = $this->pool->get(
            $this->key($area, $context),
            function (ItemInterface $item, bool &$save) use ($area, $context, &$fresh): array {
                [$fresh, $dependencies] = $this->tags->collect(
                    fn (): string => $this->inner->render($area, $context->withUncachedMarkers()),
                );
                $entry = self::split($fresh);
                // Markers missing: a host renderer does not draw them, so an
                // uncached block would be frozen in the page.
                $save = \count(array_unique($entry['holes'])) === $this->uncachedCount($area);
                if ($this->ttl !== null) {
                    $item->expiresAfter($this->ttl);
                }
                if ($this->pool instanceof TagAwareCacheInterface) {
                    $item->tag([RenderCacheTags::area($area), ...$dependencies]);
                }

                return $entry;
            },
        );

        if ($fresh !== null) {
            return self::strip($fresh);
        }

        return $this->refill($entry, $context) ?? $this->inner->render($area, $context);
    }

    public function resolveMode(ContentArea $area): RenderMode
    {
        return $this->inner->resolveMode($area);
    }

    public function renderBlock(Block $block, ?RenderContext $context = null): string
    {
        return $this->inner->renderBlock($block, $context);
    }

    public function renderSection(Section $section, ?RenderContext $context = null): string
    {
        return $this->inner->renderSection($section, $context);
    }

    private function key(ContentArea $area, RenderContext $context): string
    {
        $request = $this->requestStack->getCurrentRequest();
        $parts = [
            $this->build,
            $context->locale ?? $request?->getLocale() ?? '',
            // Asset and image URLs carry the host and base path.
            $request === null ? '' : $request->getSchemeAndHttpHost() . $request->getBasePath(),
        ];
        foreach ($this->keyParts as $part) {
            $parts[] = $part->keyPart($area, $context);
        }

        return \sprintf(
            'cb_area.%d.r%d.%s',
            (int) $area->getId(),
            $area->getPublishedRevision(),
            hash('xxh128', implode("\0", $parts)),
        );
    }

    /**
     * The page with each uncached block's view cut out, its marker kept.
     *
     * @return array{html: string, holes: list<int>}
     */
    private static function split(string $html): array
    {
        $holes = [];
        $cut = preg_replace_callback(self::HOLE, static function (array $m) use (&$holes): string {
            $holes[] = (int) $m[1];

            return self::OPEN . $m[1] . '-->';
        }, $html);

        return ['html' => $cut ?? $html, 'holes' => $holes];
    }

    private static function strip(string $html): string
    {
        return preg_replace(self::HOLE, '$2', $html) ?? $html;
    }

    /**
     * Null when a block went missing, which only a write outside Publish
     * does: the caller renders the page whole.
     *
     * @param array{html: string, holes: list<int>} $entry
     */
    private function refill(array $entry, RenderContext $context): ?string
    {
        $ids = array_values(array_unique($entry['holes']));
        if ($ids === []) {
            return $entry['html'];
        }

        $blocks = ($this->loadBlocks)($ids);
        if (\count($blocks) !== \count($ids)) {
            return null;
        }

        $views = [];
        foreach ($blocks as $block) {
            $views[self::OPEN . $block->getId() . '-->'] = $this->views->renderBlockView($block, $context);
        }

        return strtr($entry['html'], $views);
    }

    /**
     * With their column and section, which a view's decorators reach.
     *
     * @param list<int> $ids
     *
     * @return list<Block>
     */
    private function fetchBlocks(array $ids): array
    {
        /** @var list<Block> */
        return $this->em->createQuery(
            'SELECT b, c, s FROM ' . Block::class . ' b JOIN b.column c JOIN c.section s WHERE b.id IN (:ids)',
        )->setParameter('ids', $ids)->getResult();
    }

    private function uncachedCount(ContentArea $area): int
    {
        $types = [];
        foreach ($this->blockTypes->all() as $name => $type) {
            if ($type instanceof UncachedBlockInterface) {
                $types[$name] = true;
            }
        }
        if ($types === []) {
            return 0;
        }

        $count = 0;
        foreach ($this->areaBlocks->blocks($area, RenderMode::PUBLIC) as $block) {
            if (isset($types[$block->getType()])) {
                ++$count;
            }
        }

        return $count;
    }
}
