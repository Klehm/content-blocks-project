<?php

declare(strict_types=1);

namespace ContentBlocks\Kit\Tests\Icon;

use ContentBlocks\Storage\FileStorageInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/** Files under `/u/`, held in memory; counts its reads. */
final class ArrayFileStorage implements FileStorageInterface
{
    public int $reads = 0;

    /** @param array<string, string> $files */
    public function __construct(private readonly array $files)
    {
    }

    public function upload(UploadedFile $file, string $directory = ''): string
    {
        throw new \LogicException();
    }

    public function remove(string $path): void
    {
    }

    public function isStoredPath(string $value): bool
    {
        return str_starts_with($value, '/u/');
    }

    public function read(string $publicPath): ?string
    {
        ++$this->reads;

        return $this->files[$publicPath] ?? null;
    }

    public function uploadFromString(string $contents, string $extension, string $directory = ''): string
    {
        throw new \LogicException();
    }
}
