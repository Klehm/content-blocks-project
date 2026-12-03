<?php

declare(strict_types=1);

namespace ContentBlocks\Section;

use ContentBlocks\Entity\Section;

/**
 * Told which section copy came from which source during a deep clone, for
 * anything stored beside a section. Autoconfigured; `$copy` has no id yet.
 *
 * @see docs/internals/rendering.md#why-the-clone-notification-is-an-observer
 */
interface SectionCloneObserverInterface
{
    public function sectionCloned(Section $source, Section $copy): void;
}
