<?php

declare(strict_types=1);

namespace ContentBlocks\Tests\Doctrine;

use ContentBlocks\Doctrine\ContentAreaTreeLoader;
use ContentBlocks\Entity\Block;
use ContentBlocks\Entity\Column;
use ContentBlocks\Entity\ContentArea;
use ContentBlocks\Entity\Section;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\PersistentCollection;
use PHPUnit\Framework\TestCase;

final class ContentAreaTreeLoaderTest extends TestCase
{
    public function testALazyCollectionIsLoadedInOneFetchJoin(): void
    {
        $area = $this->area(sectionsLoaded: false);

        $em = $this->createMock(EntityManagerInterface::class);
        // Query is final: the call itself is the assertion.
        $em->expects($this->once())->method('createQuery')
            ->with($this->logicalAnd(
                $this->stringContains('SELECT a, s, c, b'),
                $this->stringContains('LEFT JOIN a.sections s LEFT JOIN s.columns c LEFT JOIN c.blocks b'),
            ))
            ->willThrowException(new \LogicException('queried'));

        $this->expectExceptionMessage('queried');
        (new ContentAreaTreeLoader($em))->load($area);
    }

    public function testALazyBlockListDeepInTheTreeIsEnoughToLoad(): void
    {
        $area = $this->area(sectionsLoaded: true, blocksLoaded: false);

        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->once())->method('createQuery')
            ->willThrowException(new \LogicException('queried'));

        $this->expectExceptionMessage('queried');
        (new ContentAreaTreeLoader($em))->load($area);
    }

    public function testATreeAlreadyInMemoryCostsNoQuery(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->never())->method('createQuery');

        (new ContentAreaTreeLoader($em))->load($this->area(sectionsLoaded: true));
    }

    public function testAnAreaNotYetPersistedCostsNoQuery(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->never())->method('createQuery');

        (new ContentAreaTreeLoader($em))->load(new ContentArea());
        (new ContentAreaTreeLoader($em))->load(null);
    }

    public function testWithoutAnEntityManagerItDoesNothing(): void
    {
        (new ContentAreaTreeLoader())->load($this->area(sectionsLoaded: false));

        $this->addToAssertionCount(1);
    }

    private function area(bool $sectionsLoaded, bool $blocksLoaded = true): ContentArea
    {
        $column = new Column();
        $column->addBlock(new Block());
        $this->replace($column, 'blocks', Block::class, $column->getBlocks()->toArray(), $blocksLoaded);

        $section = new Section();
        $section->addColumn($column);

        $area = new ContentArea();
        $area->addSection($section);
        $this->replace($area, 'sections', Section::class, [$section], $sectionsLoaded);
        (new \ReflectionProperty(ContentArea::class, 'id'))->setValue($area, 7);

        return $area;
    }

    /** @param list<object> $items */
    private function replace(object $owner, string $field, string $class, array $items, bool $loaded): void
    {
        $collection = new PersistentCollection(
            $this->createMock(EntityManagerInterface::class),
            new ClassMetadata($class),
            new ArrayCollection($items),
        );
        $collection->setInitialized($loaded);
        (new \ReflectionProperty($owner::class, $field))->setValue($owner, $collection);
    }
}
