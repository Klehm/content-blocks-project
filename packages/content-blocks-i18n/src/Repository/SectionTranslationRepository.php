<?php

declare(strict_types=1);

namespace ContentBlocks\I18n\Repository;

use ContentBlocks\Entity\ContentArea;
use ContentBlocks\Entity\Section;
use ContentBlocks\I18n\Entity\SectionTranslation;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<SectionTranslation>
 *
 * @internal Queried only by the package.
 */
class SectionTranslationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SectionTranslation::class);
    }

    public function findOneFor(Section $section, string $locale): ?SectionTranslation
    {
        return $this->findOneBy(['section' => $section, 'locale' => $locale]);
    }

    /**
     * @return list<SectionTranslation>
     */
    public function findForArea(ContentArea $area, ?string $locale = null): array
    {
        $qb = $this->createQueryBuilder('t')
            ->innerJoin('t.section', 's')
            ->andWhere('s.contentArea = :area')
            ->setParameter('area', $area);

        if ($locale !== null) {
            $qb->andWhere('t.locale = :locale')->setParameter('locale', $locale);
        }

        /** @var list<SectionTranslation> $rows */
        $rows = $qb->getQuery()->getResult();

        return $rows;
    }

    /**
     * @param list<int> $sectionIds
     *
     * @return list<SectionTranslation>
     */
    public function findForSectionIds(array $sectionIds): array
    {
        if ($sectionIds === []) {
            return [];
        }

        /** @var list<SectionTranslation> $rows */
        $rows = $this->createQueryBuilder('t')
            ->andWhere('t.section IN (:ids)')
            ->setParameter('ids', $sectionIds)
            ->getQuery()
            ->getResult();

        return $rows;
    }
}
