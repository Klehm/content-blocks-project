<?php

declare(strict_types=1);

namespace ContentBlocks\I18n\Lifecycle;

use ContentBlocks\Entity\Section;
use ContentBlocks\I18n\Entity\SectionTranslation;
use ContentBlocks\I18n\Repository\SectionTranslationRepository;
use ContentBlocks\Section\SectionCloneObserverInterface;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Carries a section's tab translations onto its copies, in their draft, as
 * {@see TranslationCloneObserver} does for blocks and columns.
 *
 * @see docs/internals/i18n.md#section-tabs-are-translated-beside-the-section
 */
final class SectionTranslationCloneObserver implements SectionCloneObserverInterface
{
    public function __construct(
        private readonly SectionTranslationRepository $repository,
        private readonly EntityManagerInterface $em,
    ) {
    }

    public function sectionCloned(Section $source, Section $copy): void
    {
        $sourceId = $source->getId();

        if ($sourceId === null) {
            return;
        }

        foreach ($this->repository->findForSectionIds([$sourceId]) as $row) {
            $values = $row->getEffectiveValues();

            if ($values === []) {
                continue;
            }

            $translation = new SectionTranslation($copy, $row->getLocale());
            $translation->setDraftPayload($values, $row->getEffectiveDigests());

            $this->em->persist($translation);
        }
    }
}
