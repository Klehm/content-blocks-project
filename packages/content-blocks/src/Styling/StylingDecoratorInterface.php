<?php

declare(strict_types=1);

namespace ContentBlocks\Styling;

/**
 * Renders a field added to `StylingType`, for sections and blocks at once.
 * Autoconfigured; runs after the built-in decorators.
 *
 * @see docs/guide/styling.md#extending-the-styling-sub-form
 */
interface StylingDecoratorInterface
{
    /** @param array<string, mixed> $styling effective values, never empty */
    public function decorate(array $styling, StylingTarget $target): StylingDecoration;
}
