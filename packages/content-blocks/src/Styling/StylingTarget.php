<?php

declare(strict_types=1);

namespace ContentBlocks\Styling;

/**
 * What a {@see StylingDecoratorInterface} decorates. A later version may add
 * cases: give a `match` on it a `default`.
 */
enum StylingTarget
{
    case Section;
    case Block;
}
