<?php

declare(strict_types=1);

namespace ContentBlocks\Tests\Storage;

use ContentBlocks\Storage\LocalFileStorage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class LocalFileStorageTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/cb-storage-test-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        if (is_dir($this->dir)) {
            $it = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($this->dir, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST,
            );
            foreach ($it as $file) {
                $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
            }
            rmdir($this->dir);
        }
    }

    private function makeStorage(): LocalFileStorage
    {
        return new LocalFileStorage($this->dir, '/uploads/cb');
    }

    public function testUploadStoresTheFileAndReturnsAPublicPath(): void
    {
        $tmp = tempnam(sys_get_temp_dir(), 'cb');
        file_put_contents($tmp, 'GIF89a-not-really');
        $file = new UploadedFile($tmp, 'photo.gif', 'image/gif', null, test: true);

        $path = $this->makeStorage()->upload($file, 'blocks');

        $this->assertStringStartsWith('/uploads/cb/blocks/', $path);
        $this->assertFileExists($this->dir . '/blocks/' . basename($path));
    }

    public function testUploadFromStringRoundTripsThroughReadAndRemove(): void
    {
        $storage = $this->makeStorage();

        $path = $storage->uploadFromString('binary-ish contents', 'png', 'blocks');

        $this->assertTrue($storage->isStoredPath($path));
        $this->assertStringEndsWith('.png', $path);
        $this->assertSame('binary-ish contents', $storage->read($path));

        $storage->remove($path);
        $this->assertNull($storage->read($path));
    }

    public function testIsStoredPathRejectsForeignPaths(): void
    {
        $storage = $this->makeStorage();

        $this->assertFalse($storage->isStoredPath('/other/prefix/x.png'));
        $this->assertFalse($storage->isStoredPath('https://cdn.example.com/x.png'));
        $this->assertNull($storage->read('/other/prefix/x.png'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function escapingPaths(): iterable
    {
        yield 'parent segments' => ['/uploads/cb/../secret.txt'];
        yield 'nested parent' => ['/uploads/cb/blocks/../../secret.txt'];
        yield 'dot segment' => ['/uploads/cb/./blocks/../../secret.txt'];
        yield 'empty segment' => ['/uploads/cb//secret.txt'];
        yield 'backslash' => ['/uploads/cb/..\\secret.txt'];
        yield 'nul byte' => ["/uploads/cb/x.png\0.txt"];
        yield 'prefix only' => ['/uploads/cb/'];
    }

    #[DataProvider('escapingPaths')]
    public function testAPathLeavingTheUploadDirIsNeitherStoredNorReadNorRemoved(
        string $path,
    ): void {
        $storage = $this->makeStorage();
        $storage->uploadFromString('inside', 'png', 'blocks');
        $secret = $this->dir . '/../secret.txt';
        file_put_contents($secret, 'APP_SECRET=leak');

        try {
            $this->assertFalse($storage->isStoredPath($path));
            $this->assertNull($storage->read($path));
            $storage->remove($path);
            $this->assertFileExists($secret);
        } finally {
            @unlink($secret);
        }
    }

    public function testASymlinkPointingOutOfTheUploadDirIsNotFollowed(): void
    {
        $storage = $this->makeStorage();
        $storage->uploadFromString('inside', 'png', 'blocks');
        $outside = tempnam(sys_get_temp_dir(), 'cb-outside');
        file_put_contents($outside, 'APP_SECRET=leak');
        symlink($outside, $this->dir . '/blocks/link.txt');

        try {
            $this->assertNull($storage->read('/uploads/cb/blocks/link.txt'));
            $storage->remove('/uploads/cb/blocks/link.txt');
            $this->assertFileExists($outside);
        } finally {
            @unlink($this->dir . '/blocks/link.txt');
            @unlink($outside);
        }
    }

    public function testListAssetsOnAStorageThatWasNeverWrittenToIsEmptyRatherThanAnError(): void
    {
        $this->assertSame([], iterator_to_array($this->makeStorage()->listAssets()));
    }

    /**
     * The sweep compares inventory paths against strings stored in block data,
     * so the two have to be spelled by the same rule — including the
     * sub-directory.
     */
    public function testListAssetsSpellsPathsExactlyAsUploadDid(): void
    {
        $storage = $this->makeStorage();
        $uploaded = [
            $storage->uploadFromString('one', 'png', 'blocks'),
            $storage->uploadFromString('two', 'png', 'blocks/nested'),
            $storage->uploadFromString('three', 'pdf'),
        ];

        $listed = array_map(
            static fn ($asset) => $asset->publicPath,
            iterator_to_array($storage->listAssets()),
        );

        sort($uploaded);
        sort($listed);
        $this->assertSame($uploaded, $listed);
    }

    public function testListAssetsReportsSizeAndModificationTime(): void
    {
        $storage = $this->makeStorage();
        $path = $storage->uploadFromString('12345', 'png', 'blocks');

        $assets = iterator_to_array($storage->listAssets());

        $this->assertCount(1, $assets);
        $this->assertSame($path, $assets[0]->publicPath);
        $this->assertSame(5, $assets[0]->size);
        $this->assertLessThanOrEqual(2, abs($assets[0]->lastModifiedAt->getTimestamp() - time()));
    }

    /**
     * Losing the race to create the directory raises a mkdir() warning. A
     * handler that throws on warnings, like Symfony's in debug, must not see it.
     */
    public function testAFailedMkdirDoesNotReachAThrowingErrorHandler(): void
    {
        mkdir($this->dir);
        file_put_contents($this->dir . '/blocks', 'a file where the directory goes');

        set_error_handler(static function (int $level, string $message): bool {
            if ((error_reporting() & $level) !== 0) {
                throw new \ErrorException($message, 0, $level);
            }

            return true;
        });

        try {
            $this->expectException(\RuntimeException::class);
            $this->expectExceptionMessage('Failed to create directory');
            $this->makeStorage()->uploadFromString('x', 'png', 'blocks');
        } finally {
            restore_error_handler();
        }
    }
}
