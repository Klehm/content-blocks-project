<?php

declare(strict_types=1);

namespace ContentBlocks\Link;

/**
 * The render cache tag of a link target. A host invalidates it through
 * {@see \ContentBlocks\Rendering\Cache\RenderCacheTags} when the target moves.
 *
 * @see docs/guide/links.md#the-render-cache
 */
final class LinkCacheTags
{
    public static function for(string $provider, string|int $id): string
    {
        $id = (string) $id;
        // A tag refuses `{}()/\@:`; an id holding one is hashed.
        $safe = preg_match('/^[A-Za-z0-9_.-]{1,64}$/D', $id) === 1
            ? $id
            : '~' . substr(hash('sha256', $id), 0, 24);

        return 'cb_link.' . $provider . '.' . $safe;
    }
}
