<?php

declare(strict_types=1);

namespace ContentBlocks\Media\Tests\Image;

use ContentBlocks\Image\ImageUrlResolverInterface;
use ContentBlocks\Image\PassthroughImageUrlResolver;
use ContentBlocks\Image\ResolvedImage;
use ContentBlocks\Media\Image\LibraryImageUrlResolver;
use ContentBlocks\Media\Storage\MediaRecord;
use ContentBlocks\Media\Storage\MediaRows;
use ContentBlocks\Media\Tests\Fixtures\DbalFailure;
use ContentBlocks\Media\Tests\Fixtures\InMemoryConnection;
use PHPUnit\Framework\TestCase;

final class LibraryImageUrlResolverTest extends TestCase
{
    private InMemoryConnection $db;

    protected function setUp(): void
    {
        $this->db = new InMemoryConnection($this);
        (new MediaRows($this->db->connection()))
            ->add(MediaRecord::describe('/u/hero.jpg', 'hero.jpg', 'image/jpeg', 3, [1600, 900]));
    }

    public function testALibraryImageGetsItsOwnSize(): void
    {
        $image = $this->resolver()->resolve('/u/hero.jpg', 800);

        $this->assertSame(['/u/hero.jpg', 1600, 900], [$image->src, $image->width, $image->height]);
    }

    public function testAnImageOutsideTheLibraryIsLeftAsTheHostResolvedIt(): void
    {
        $image = $this->resolver()->resolve('https://cdn.test/a.jpg');

        $this->assertSame(['https://cdn.test/a.jpg', null, null], [$image->src, $image->width, $image->height]);
    }

    public function testTheHostResolversUrlAndCandidatesAreKept(): void
    {
        $inner = new class () implements ImageUrlResolverInterface {
            public function resolve(string $src, ?int $width = null, ?int $height = null): ResolvedImage
            {
                return new ResolvedImage($src . '?w=800', $src . ' 800w', '800px');
            }
        };

        $image = $this->resolver($inner)->resolve('/u/hero.jpg', 800);

        $this->assertSame(
            ['/u/hero.jpg?w=800', '/u/hero.jpg 800w', '800px', 1600, 900],
            [$image->src, $image->srcset, $image->sizes, $image->width, $image->height],
        );
    }

    public function testASizeTheHostAlreadyKnowsCostsNoLookup(): void
    {
        $inner = new class () implements ImageUrlResolverInterface {
            public function resolve(string $src, ?int $width = null, ?int $height = null): ResolvedImage
            {
                return new ResolvedImage($src, width: 10, height: 5);
            }
        };

        $image = $this->resolver($inner)->resolve('/u/hero.jpg');

        $this->assertSame([10, 5], [$image->width, $image->height]);
        $this->assertSame(0, $this->db->reads);
    }

    public function testAFileIsLookedUpOncePerRequest(): void
    {
        $resolver = $this->resolver();
        $resolver->resolve('/u/hero.jpg');
        $resolver->resolve('/u/hero.jpg', 400);
        $resolver->resolve('/u/none.jpg');
        $resolver->resolve('/u/none.jpg');
        $this->assertSame(2, $this->db->reads);

        $resolver->reset();
        $resolver->resolve('/u/hero.jpg');
        $this->assertSame(3, $this->db->reads);
    }

    public function testAMissingTableRendersWithoutTheSize(): void
    {
        $this->db->failWith = DbalFailure::make();

        $this->assertNull($this->resolver()->resolve('/u/hero.jpg')->width);
    }

    private function resolver(?ImageUrlResolverInterface $inner = null): LibraryImageUrlResolver
    {
        return new LibraryImageUrlResolver(
            $inner ?? new PassthroughImageUrlResolver(),
            new MediaRows($this->db->connection()),
        );
    }
}
