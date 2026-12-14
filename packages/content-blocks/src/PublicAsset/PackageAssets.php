<?php

declare(strict_types=1);

namespace ContentBlocks\PublicAsset;

use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The files `AssetController` serves, by name, so a template can put their
 * version in the URL it links.
 *
 * @internal
 */
final class PackageAssets
{
    private const CSS = 'text/css; charset=UTF-8';
    private const JS = 'application/javascript; charset=UTF-8';

    /**
     * Prepended, not @import-ed, for the builder: served raw, an @import would
     * resolve against the public mount, where no route serves the tokens.
     *
     * @var array<string, array{0: list<string>, 1: string}>
     */
    private const FILES = [
        'layout' => [['/styles/layout.css'], self::CSS],
        'styling' => [['/styles/styling.css'], self::CSS],
        'builder' => [['/styles/tokens.css', '/styles/builder.css'], self::CSS],
        'slider' => [['/slider.js'], self::JS],
        'panels' => [['/panels.js'], self::JS],
        'preview_overlay' => [['/preview-overlay.js'], self::JS],
    ];

    /** What a public page links; the builder's own files stay unlayered. */
    private const LAYERED = ['layout', 'styling'];

    /** @return list<string> */
    public static function names(): array
    {
        return array_keys(self::FILES);
    }

    /** Null when a file is missing. */
    public static function content(string $name): ?string
    {
        $parts = [];
        foreach (self::FILES[$name][0] ?? [] as $file) {
            $part = @file_get_contents(\dirname(__DIR__, 2) . '/assets' . $file);
            if ($part === false) {
                return null;
            }
            $parts[] = $part;
        }

        return $parts === [] ? null : implode("\n", $parts);
    }

    /** As served: what the route answers, and what its `?v=` hashes. */
    public static function served(string $name, CssLayer $layer): ?string
    {
        $content = self::content($name);

        return $content !== null && \in_array($name, self::LAYERED, true)
            ? $layer->wrap($content)
            : $content;
    }

    /** The versioned URL a page links, by the route each file has. */
    public static function url(UrlGeneratorInterface $router, string $name, CssLayer $layer): string
    {
        $content = self::served($name, $layer);
        $params = $content === null ? [] : ['v' => StaticAssetResponse::version($content)];

        return $router->generate('content_blocks_asset_' . $name, $params);
    }

    public static function contentType(string $name): string
    {
        return self::FILES[$name][1] ?? self::CSS;
    }
}
