<?php

declare(strict_types=1);

namespace ContentBlocks\Kit\Twig;

use ContentBlocks\Kit\Style\CornerRadius;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * `cb_kit_radius(data.borderRadius)`: the `border-radius` of each viewport,
 * keyed by its variable suffix (`''`, `-t`, `-m`).
 */
final class RadiusExtension extends AbstractExtension
{
    public function getFunctions(): array
    {
        return [new TwigFunction('cb_kit_radius', CornerRadius::values(...))];
    }
}
