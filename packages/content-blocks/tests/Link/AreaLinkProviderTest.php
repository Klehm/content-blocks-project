<?php

declare(strict_types=1);

namespace ContentBlocks\Tests\Link;

use ContentBlocks\Entity\ContentArea;
use ContentBlocks\Link\AreaLinkProvider;
use ContentBlocks\Link\LinkContext;
use ContentBlocks\Preview\ContentAreaUrlResolverInterface;
use ContentBlocks\Replace\ContentAreaProviderInterface;
use ContentBlocks\Replace\DefaultContentAreaProvider;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;

/**
 * search() drives a Doctrine Query, which cannot be doubled: its happy path is
 * in e2e/link-references.spec.js, the sandbox enabling the provider.
 */
final class AreaLinkProviderTest extends TestCase
{
    public function testAreasResolveToTheirOwnersUrlTaggedWithTheTargetArea(): void
    {
        $provider = $this->provider([$this->area(3), $this->area(4)], static function (ContentArea $a): string {
            if ($a->getId() === 4) {
                throw new \RuntimeException('No page owns area #4');
            }

            return '/page/' . $a->getId();
        });

        $links = $provider->resolveMany(['3', '4', 'x'], new LinkContext());

        $this->assertSame(['3'], array_map('strval', array_keys($links)));
        $this->assertSame('/page/3', $links[3]?->url);
        $this->assertSame('Area 3', $links[3]?->label);
        $this->assertSame(['cb_area_3'], $links[3]?->cacheTags);
    }

    public function testNonNumericIdsAskNothing(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->never())->method('getRepository');
        $provider = new AreaLinkProvider(
            $em,
            $this->createStub(ContentAreaProviderInterface::class),
            $this->createStub(ContentAreaUrlResolverInterface::class),
        );

        $this->assertSame([], $provider->resolveMany(['abc'], new LinkContext()));
        $this->assertSame('area', $provider->getKey());
        $this->assertSame('Content areas', $provider->getLabel());
    }

    public function testTheDefaultProviderIsNotAskedATextItCannotSearch(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->never())->method('createQueryBuilder');
        $provider = new AreaLinkProvider(
            $em,
            new DefaultContentAreaProvider($em),
            $this->createStub(ContentAreaUrlResolverInterface::class),
        );

        $this->assertSame([], $provider->search('about', new LinkContext(), 10));
    }

    /** @param list<ContentArea> $areas */
    private function provider(array $areas, \Closure $url): AreaLinkProvider
    {
        $repository = $this->createStub(EntityRepository::class);
        $repository->method('findBy')->willReturn($areas);
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($repository);
        $labels = $this->createStub(ContentAreaProviderInterface::class);
        $labels->method('getLabel')->willReturnCallback(static fn (ContentArea $a): string => 'Area ' . $a->getId());
        $urls = $this->createStub(ContentAreaUrlResolverInterface::class);
        $urls->method('resolve')->willReturnCallback($url);

        return new AreaLinkProvider($em, $labels, $urls);
    }

    private function area(int $id): ContentArea
    {
        $area = new ContentArea();
        (new \ReflectionProperty(ContentArea::class, 'id'))->setValue($area, $id);

        return $area;
    }
}
