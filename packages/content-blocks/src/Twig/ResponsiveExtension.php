<?php

declare(strict_types=1);

namespace ContentBlocks\Twig;

use ContentBlocks\Responsive\Responsive;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * `cb_responsive()`, `cb_responsive_vars()` and `cb_responsive_classes()`:
 * a per-viewport setting read back in a view.
 *
 * @see docs/guide/responsive-settings.md
 */
final class ResponsiveExtension extends AbstractExtension
{
    /**
     * @return list<TwigFunction>
     */
    public function getFunctions(): array
    {
        return [
            new TwigFunction('cb_responsive', static fn (mixed $value, mixed $default = null, bool $inherit = true): array
                => Responsive::resolve($value, null, $default, $inherit)),
            new TwigFunction('cb_responsive_vars', Responsive::cssVariables(...)),
            new TwigFunction('cb_responsive_classes', Responsive::classes(...)),
        ];
    }
}
