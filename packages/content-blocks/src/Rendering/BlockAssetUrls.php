<?php

declare(strict_types=1);

namespace ContentBlocks\Rendering;

use ContentBlocks\BlockType\BlockAssets;
use ContentBlocks\PublicAsset\CssLayer;
use ContentBlocks\PublicAsset\PackageAssets;
use Symfony\Component\Asset\Packages;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Turns the assets blocks declare into the URLs a page links, deduplicated in
 * order. Paths go through `assets.packages` when the host has it.
 *
 * @see docs/internals/rendering.md#css-and-js-a-block-declares
 */
final class BlockAssetUrls
{
    private const PACKAGE = 'content-blocks:';

    /** What a public page may link of the package's files. */
    private const PUBLIC = ['slider', 'panels'];

    public function __construct(
        private readonly ?Packages $packages = null,
        private readonly ?EntrypointResolverInterface $entrypoints = null,
        private readonly ?UrlGeneratorInterface $router = null,
        private readonly CssLayer $layer = new CssLayer(),
    ) {
    }

    /**
     * @param iterable<BlockAssets> $assets
     *
     * @return array{
     *     stylesheets: list<string>,
     *     scripts: list<string>,
     *     modules: list<string>,
     * }
     */
    public function collect(iterable $assets): array
    {
        $out = ['stylesheets' => [], 'scripts' => [], 'modules' => []];
        foreach ($assets as $set) {
            foreach (['stylesheets', 'scripts', 'modules'] as $kind) {
                foreach ($set->{$kind} as $path) {
                    $url = $this->url($path);
                    if ($url !== null) {
                        $out[$kind][$url] = true;
                    }
                }
            }
            foreach ($set->entries as $entry) {
                // Final URLs from the adapter: not resolved a second time.
                $files = $this->entrypoints()->resolve($entry);
                foreach (['stylesheets', 'scripts', 'modules'] as $kind) {
                    foreach ($files->{$kind} as $url) {
                        $out[$kind][$url] = true;
                    }
                }
            }
        }

        return array_map(array_keys(...), $out);
    }

    private function entrypoints(): EntrypointResolverInterface
    {
        return $this->entrypoints ?? throw new \LogicException('A block declares entries, and no EntrypointResolverInterface is registered: install symfony/webpack-encore-bundle, or alias one.');
    }

    private function url(string $path): ?string
    {
        // `content-blocks:slider`: one of the package's public files.
        if (str_starts_with($path, self::PACKAGE)) {
            $name = substr($path, \strlen(self::PACKAGE));

            return $this->router !== null && \in_array($name, self::PUBLIC, true)
                ? PackageAssets::url($this->router, $name, $this->layer)
                : null;
        }
        // Already a URL: an absolute path, `//cdn…` or a scheme.
        if ($this->packages === null || preg_match('#^(/|[a-z][a-z0-9+.-]*:)#i', $path) === 1) {
            return $path;
        }

        return $this->packages->getUrl($path);
    }
}
