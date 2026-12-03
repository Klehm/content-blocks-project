<?php

declare(strict_types=1);

namespace ContentBlocks\Section;

use ContentBlocks\Entity\Section;

/**
 * Fans a section clone notification out to every
 * {@see SectionCloneObserverInterface}. Empty by default.
 */
final class SectionCloneObserverCollection
{
    /**
     * @param iterable<SectionCloneObserverInterface> $observers
     */
    public function __construct(
        private readonly iterable $observers = [],
    ) {
    }

    public function sectionCloned(Section $source, Section $copy): void
    {
        foreach ($this->observers as $observer) {
            $observer->sectionCloned($source, $copy);
        }
    }
}
