<?php

declare(strict_types=1);

namespace ContentBlocks\Doctrine;

use ContentBlocks\Entity\ContentArea;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\PersistentCollection;

/**
 * Loads an area's sections, columns and blocks in one query, so walking the
 * tree costs one round trip instead of one per section and per column.
 *
 * @see docs/internals/rendering.md#the-tree-is-loaded-in-one-query
 *
 * @internal
 */
final class ContentAreaTreeLoader
{
    /** Without Doctrine ORM wired, every call is a no-op. */
    public function __construct(private readonly ?EntityManagerInterface $em = null)
    {
    }

    public function load(?ContentArea $area): void
    {
        if ($this->em === null || $area === null || $area->getId() === null || !self::needsLoading($area)) {
            return;
        }

        $this->em->createQuery(
            'SELECT a, s, c, b FROM ' . ContentArea::class . ' a'
            . ' LEFT JOIN a.sections s LEFT JOIN s.columns c LEFT JOIN c.blocks b'
            . ' WHERE a.id = :id ORDER BY s.position, c.position, b.position',
        )->setParameter('id', $area->getId())->getResult();
    }

    /** A collection already in memory is left alone, changes and all. */
    private static function needsLoading(ContentArea $area): bool
    {
        if (self::isLazy($area->getSections())) {
            return true;
        }

        foreach ($area->getSections() as $section) {
            if (self::isLazy($section->getColumns())) {
                return true;
            }
            foreach ($section->getColumns() as $column) {
                if (self::isLazy($column->getBlocks())) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @template T of object
     *
     * @param Collection<int, T> $collection
     */
    private static function isLazy(Collection $collection): bool
    {
        return $collection instanceof PersistentCollection && !$collection->isInitialized();
    }
}
