<?php

declare(strict_types=1);

namespace ContentBlocks\Twig;

use ContentBlocks\Rendering\Cache\RenderCacheTags;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * `cb_cache_tag(...tags)`: what a block's view depends on, for the render
 * cache (prints nothing); `cb_cache_area_tag(area)`: an area's own tag.
 */
final class RenderCacheExtension extends AbstractExtension
{
    public function __construct(private readonly RenderCacheTags $tags = new RenderCacheTags())
    {
    }

    /**
     * @return list<TwigFunction>
     */
    public function getFunctions(): array
    {
        return [
            new TwigFunction('cb_cache_tag', function (string ...$tags): string {
                $this->tags->add(...$tags);

                return '';
            }),
            new TwigFunction('cb_cache_area_tag', RenderCacheTags::area(...)),
        ];
    }
}
