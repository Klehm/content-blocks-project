<?php

declare(strict_types=1);

namespace ContentBlocks\Media\Image;

use ContentBlocks\Image\ImageUrlResolverInterface;
use ContentBlocks\Image\ResolvedImage;
use ContentBlocks\Media\Storage\MediaRows;
use Doctrine\DBAL\Exception as DbalException;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Adds a library file's own width and height to the image the host's resolver
 * returns, so a view can reserve its box before the file arrives.
 *
 * @see docs/internals/media.md#a-library-image-knows-its-size
 */
final class LibraryImageUrlResolver implements ImageUrlResolverInterface, ResetInterface
{
    /** @var array<string, array{int, int}|null> */
    private array $sizes = [];

    public function __construct(
        private readonly ImageUrlResolverInterface $inner,
        private readonly MediaRows $rows,
    ) {
    }

    public function resolve(string $src, ?int $width = null, ?int $height = null): ResolvedImage
    {
        $image = $this->inner->resolve($src, $width, $height);
        if ($image->width !== null && $image->height !== null) {
            return $image;
        }

        $size = $this->size($src);

        return $size === null
            ? $image
            : new ResolvedImage($image->src, $image->srcset, $image->sizes, $size[0], $size[1]);
    }

    public function reset(): void
    {
        $this->sizes = [];
    }

    /** @return array{int, int}|null */
    private function size(string $src): ?array
    {
        if (!\array_key_exists($src, $this->sizes)) {
            try {
                $this->sizes[$src] = $this->rows->dimensions($src);
            } catch (DbalException) {
                // A page renders without the size rather than not at all.
                $this->sizes[$src] = null;
            }
        }

        return $this->sizes[$src];
    }
}
