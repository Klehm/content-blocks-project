<?php

declare(strict_types=1);

namespace ContentBlocks\Kit\Twig;

use ContentBlocks\Kit\Icon\IconRegistry;
use ContentBlocks\Kit\Icon\SvgIconRenderer;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * `cb_kit_icon()` trusts its sources, host code only; an uploaded file goes
 * through `cb_kit_custom_icon()`, which always cleans it.
 *
 * @see docs/internals/kit.md#why-views-check-a-token-shape-not-a-value-list
 */
final class IconExtension extends AbstractExtension
{
    public function __construct(
        private readonly IconRegistry $icons,
        private readonly ?SvgIconRenderer $customIcons = null,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('cb_kit_icon', $this->icon(...), ['is_safe' => ['html']]),
            new TwigFunction('cb_kit_custom_icon', $this->customIcon(...), ['is_safe' => ['html']]),
        ];
    }

    public function icon(string $name, int $size = 24): string
    {
        return $this->icons->svg($name, $size) ?? '';
    }

    /** '' when the file is missing or is not a usable SVG. */
    public function customIcon(string $path, int $size = 24): string
    {
        return $this->customIcons?->renderStored($path, $size) ?? '';
    }
}
