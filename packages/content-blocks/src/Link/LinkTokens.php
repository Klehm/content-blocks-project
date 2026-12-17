<?php

declare(strict_types=1);

namespace ContentBlocks\Link;

/**
 * Finds and rewrites the references of a payload: whole values, and the
 * `href` of a link inside HTML, which is unwrapped when it goes.
 *
 * @internal
 *
 * @see docs/internals/links.md#in-rich-text
 */
final class LinkTokens
{
    // `[^>]` does not stop at a `>` inside a quoted attribute; editors write
    // `&gt;` there, and an `href` is all that is read.
    private const ANCHOR = '~<a\b([^>]*?)\bhref\s*=\s*(["\'])\s*(cb-link:[^"\'\s>]*)\s*\2([^>]*)>(.*?)</a\s*>~is';

    /**
     * @param array<array-key, mixed> $data
     *
     * @return list<LinkReference>
     */
    public static function collect(array $data): array
    {
        $references = [];
        array_walk_recursive($data, static function (mixed $value) use (&$references): void {
            if (!\is_string($value) || !str_contains($value, LinkReference::PREFIX)) {
                return;
            }
            $whole = LinkReference::parse($value);
            if ($whole !== null) {
                $references[] = $whole;

                return;
            }
            if (preg_match_all(self::ANCHOR, $value, $matches) > 0) {
                foreach ($matches[3] as $token) {
                    $reference = LinkReference::parse(html_entity_decode($token, \ENT_QUOTES | \ENT_HTML5));
                    if ($reference !== null) {
                        $references[] = $reference;
                    }
                }
            }
        });

        return $references;
    }

    /**
     * $url answers each reference with its URL, or null when it is gone: a
     * whole value becomes '', a link in HTML keeps its text and loses its tag.
     *
     * @param array<array-key, mixed>              $data
     * @param callable(LinkReference): (string|null) $url
     *
     * @return array<array-key, mixed>
     */
    public static function replace(array $data, callable $url): array
    {
        foreach ($data as $key => $value) {
            if (\is_array($value)) {
                $data[$key] = self::replace($value, $url);
            } elseif (\is_string($value) && str_contains($value, LinkReference::PREFIX)) {
                $data[$key] = self::replaceIn($value, $url);
            }
        }

        return $data;
    }

    /** @param callable(LinkReference): (string|null) $url */
    private static function replaceIn(string $value, callable $url): string
    {
        if (LinkReference::isToken($value)) {
            $reference = LinkReference::parse($value);

            return $reference === null ? '' : ($url($reference) ?? '');
        }

        return (string) preg_replace_callback(self::ANCHOR, static function (array $m) use ($url): string {
            $reference = LinkReference::parse(html_entity_decode($m[3], \ENT_QUOTES | \ENT_HTML5));
            $resolved = $reference === null ? null : $url($reference);
            if ($resolved === null || $resolved === '') {
                return $m[5];
            }
            $href = htmlspecialchars($resolved, \ENT_QUOTES | \ENT_HTML5, 'UTF-8');

            return '<a' . $m[1] . 'href=' . $m[2] . $href . $m[2] . $m[4] . '>' . $m[5] . '</a>';
        }, $value);
    }
}
