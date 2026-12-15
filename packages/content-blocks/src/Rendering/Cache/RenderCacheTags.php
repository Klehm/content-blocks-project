<?php

declare(strict_types=1);

namespace ContentBlocks\Rendering\Cache;

use ContentBlocks\Entity\ContentArea;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\TagAwareCacheInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * What a cached render depends on beyond its area: a resolver or a view tags
 * it, a host listener invalidates the tag. A no-op while the cache is off.
 *
 * @see docs/guide/caching.md#what-else-the-render-depends-on
 */
final class RenderCacheTags implements ResetInterface
{
    // Symfony's reserved characters for a cache tag.
    private const RESERVED = '{}()/\@:';

    /** @var list<array<string, true>> */
    private array $frames = [];

    public function __construct(private readonly ?CacheInterface $pool = null)
    {
    }

    /** Invalidated by every Publish of that area. */
    public static function area(ContentArea|int $area): string
    {
        return 'cb_area_' . ($area instanceof ContentArea ? (int) $area->getId() : $area);
    }

    /**
     * Adds the tags to the render being stored, and to any render holding it.
     *
     * @throws \InvalidArgumentException on an empty tag or a reserved character
     */
    public function add(string ...$tags): void
    {
        foreach ($tags as $tag) {
            self::check($tag);
        }
        foreach (array_keys($this->frames) as $i) {
            foreach ($tags as $tag) {
                $this->frames[$i][$tag] = true;
            }
        }
    }

    /**
     * False when there is nothing to invalidate in: no cache, or a pool
     * without tags, where entries expire with the ttl.
     */
    public function invalidate(string ...$tags): bool
    {
        foreach ($tags as $tag) {
            self::check($tag);
        }
        if (!$this->pool instanceof TagAwareCacheInterface) {
            return false;
        }

        return $tags === [] || $this->pool->invalidateTags(array_values($tags));
    }

    /**
     * @internal the render cache's: runs a render, returns it with its tags
     *
     * @template T
     *
     * @param callable(): T $render
     *
     * @return array{T, list<string>}
     */
    public function collect(callable $render): array
    {
        $this->frames[] = [];
        $depth = \count($this->frames);
        try {
            $result = $render();
        } finally {
            $tags = array_keys($this->frames[$depth - 1] ?? []);
            $this->frames = \array_slice($this->frames, 0, $depth - 1);
        }

        return [$result, array_map('strval', $tags)];
    }

    public function reset(): void
    {
        $this->frames = [];
    }

    private static function check(string $tag): void
    {
        if ($tag === '' || strpbrk($tag, self::RESERVED) !== false) {
            throw new \InvalidArgumentException(\sprintf('A render cache tag must be non-empty and hold none of "%s"; got "%s".', self::RESERVED, $tag, ));
        }
    }
}
