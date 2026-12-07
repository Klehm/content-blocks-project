<?php

declare(strict_types=1);

namespace ContentBlocks\Transfer;

use function Symfony\Component\String\u;

/**
 * Turns a host's free text into a zip name and its download header.
 *
 * @internal
 */
final class ExportFilename
{
    private const MAX_LENGTH = 120;

    private function __construct()
    {
    }

    /** The name with its `.zip`, or null when nothing usable is left. */
    public static function clean(string $name): ?string
    {
        // Null on invalid UTF-8, which then reads as blank.
        $name = (string) preg_replace('/\p{C}+/u', ' ', $name);
        $name = (string) preg_replace('/\.zip\s*$/i', '', $name);
        $name = (string) preg_replace('#\s*[/\\\\:*?"<>|][\s/\\\\:*?"<>|]*#u', '-', $name);
        $name = (string) preg_replace('/\s+/u', ' ', $name);
        $name = trim(mb_substr(trim($name, ' .-'), 0, self::MAX_LENGTH), ' .-');

        return $name === '' ? null : $name . '.zip';
    }

    /** @param string $filename a name `clean()` returned */
    public static function disposition(string $filename): string
    {
        $ascii = preg_replace('#[^\x20-\x7E]|["%/\\\\?]#', '_', u($filename)->ascii()->toString());
        $header = sprintf('attachment; filename="%s"', $ascii);

        return $ascii === $filename
            ? $header
            : $header . "; filename*=UTF-8''" . rawurlencode($filename);
    }
}
