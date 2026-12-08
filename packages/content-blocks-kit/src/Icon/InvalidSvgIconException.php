<?php

declare(strict_types=1);

namespace ContentBlocks\Kit\Icon;

/**
 * An SVG the kit will not draw as an icon. `$reason` is the last segment of
 * the `cb_kit.block.icon.error.*` message shown to the editor.
 */
final class InvalidSvgIconException extends \RuntimeException
{
    public const INVALID = 'invalid';
    public const TOO_LARGE = 'too_large';
    public const STYLESHEET = 'stylesheet';
    public const UNSUPPORTED = 'unsupported';
    public const EMPTY = 'empty';

    public function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }
}
