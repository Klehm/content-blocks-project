<?php

declare(strict_types=1);

namespace ContentBlocks\Kit\Icon;

use ContentBlocks\Storage\FileStorageInterface;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Cache\CacheInterface;

/**
 * Draws any SVG as a one-colour icon, always cleaned. One that cannot be drawn
 * is logged and renders as an empty string.
 *
 * @see docs/internals/kit.md#an-uploaded-icon-is-a-mask
 */
final class SvgIconRenderer
{
    public function __construct(
        private readonly FileStorageInterface $storage,
        private readonly ?CacheInterface $cache = null,
        private readonly ?LoggerInterface $logger = null,
        private readonly SvgIconNormalizer $normalizer = new SvgIconNormalizer(),
    ) {
    }

    /** An SVG an editor uploaded, by its stored path. */
    public function renderStored(string $path, int $size, string $class = ''): string
    {
        return $this->draw('path|' . $path, $path, fn (): string => $this->normalizeStored($path), $size, $class);
    }

    /** An SVG the host supplies, in any format: its own theme's pictograms. */
    public function render(string $svg, int $size, string $class = ''): string
    {
        return $this->draw('svg|' . $svg, 'inline', fn (): string => $this->normalizer->normalize($svg), $size, $class);
    }

    /**
     * Uncached: what a form checks before accepting the file.
     *
     * @throws InvalidSvgIconException
     */
    public function assertStored(string $path): void
    {
        $this->normalizeStored($path);
    }

    /** @throws InvalidSvgIconException */
    private function normalizeStored(string $path): string
    {
        $svg = $this->storage->isStoredPath($path) ? $this->storage->read($path) : null;
        if ($svg === null) {
            throw new InvalidSvgIconException(InvalidSvgIconException::INVALID, 'The file is not in the storage.');
        }

        return $this->normalizer->normalize($svg);
    }

    /** @param \Closure(): string $normalize */
    private function draw(string $key, string $source, \Closure $normalize, int $size, string $class): string
    {
        // A refusal throws out of the callback, so it is never cached.
        $key = 'cb_kit_icon.' . SvgIconNormalizer::VERSION . '.' . hash('sha256', $key);
        try {
            $svg = $this->cache === null ? $normalize() : $this->cache->get($key, $normalize);
        } catch (InvalidSvgIconException $e) {
            $this->logger?->warning('Icon "{source}" cannot be drawn: {reason}', [
                'source' => $source,
                'reason' => $e->getMessage(),
            ]);

            return '';
        }

        // Drawn per render, after the cache: a shared id breaks every copy
        // when the first one sits in a `display: none` container.
        $svg = str_replace(SvgIconNormalizer::ID_PLACEHOLDER, 'cb-kit-icon-' . bin2hex(random_bytes(6)), $svg);
        $class = $class === '' ? '' : sprintf(' class="%s"', htmlspecialchars($class, \ENT_QUOTES | \ENT_SUBSTITUTE));

        return sprintf('<svg%s width="%d" height="%2$d"', $class, $size) . substr($svg, \strlen('<svg'));
    }
}
