<?php

declare(strict_types=1);

namespace ContentBlocks\Section;

/**
 * Adds or redraws tab styles. Autoconfigured; read after the built-in styles
 * and the config, so a provider re-using a name wins.
 *
 * @see docs/guide/section-tabs.md#tab-styles
 */
interface TabStyleProviderInterface
{
    /** @return iterable<TabStyle> */
    public function getTabStyles(): iterable;
}
