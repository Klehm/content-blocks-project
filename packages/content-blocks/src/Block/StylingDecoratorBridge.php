<?php

declare(strict_types=1);

namespace ContentBlocks\Block;

use ContentBlocks\Entity\Block;
use ContentBlocks\Styling\StylingDecoratorInterface;
use ContentBlocks\Styling\StylingTarget;

/**
 * Runs every {@see StylingDecoratorInterface} on a block's `styling`.
 *
 * @internal
 */
final class StylingDecoratorBridge implements BlockDecoratorInterface
{
    /** @param iterable<StylingDecoratorInterface> $decorators */
    public function __construct(
        private readonly iterable $decorators,
    ) {
    }

    public function decorate(array $data, Block $block): BlockDecoration
    {
        $result = new BlockDecoration();
        $styling = $data['styling'] ?? null;
        if (!\is_array($styling) || $styling === []) {
            return $result;
        }
        foreach ($this->decorators as $decorator) {
            $own = $decorator->decorate($styling, StylingTarget::Block);
            $result = $result->merge(
                new BlockDecoration($own->classes, $own->attributes, $own->inlineStyles),
            );
        }

        return $result;
    }
}
