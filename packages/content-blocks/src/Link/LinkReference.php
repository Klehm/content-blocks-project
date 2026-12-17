<?php

declare(strict_types=1);

namespace ContentBlocks\Link;

/**
 * A stored link to a host's page: `cb-link:{provider}:{id}[#fragment]`,
 * built into a URL at render time.
 *
 * @see docs/guide/links.md
 */
final class LinkReference
{
    public const PREFIX = 'cb-link:';

    private const PROVIDER = '[a-z0-9_]+';
    private const FRAGMENT = '[A-Za-z0-9._~-]+';

    private function __construct(
        public readonly string $provider,
        public readonly string $id,
        public readonly ?string $fragment,
    ) {
    }

    /** @throws \InvalidArgumentException on a bad provider, id or fragment */
    public static function create(string $provider, string|int $id, ?string $fragment = null): self
    {
        $id = (string) $id;
        if (preg_match('/^' . self::PROVIDER . '$/D', $provider) !== 1 || $id === '') {
            throw new \InvalidArgumentException(\sprintf('Invalid link reference "%s:%s".', $provider, $id));
        }
        if ($fragment === '') {
            $fragment = null;
        }
        if ($fragment !== null && preg_match('/^' . self::FRAGMENT . '$/D', $fragment) !== 1) {
            throw new \InvalidArgumentException(\sprintf('Invalid link fragment "%s".', $fragment));
        }

        return new self($provider, $id, $fragment);
    }

    /** Null for anything that is not a well-formed token, a URL included. */
    public static function parse(mixed $value): ?self
    {
        if (!self::isToken($value)) {
            return null;
        }
        $pattern = '/^cb-link:(' . self::PROVIDER . '):([^#\s]+)(?:#(' . self::FRAGMENT . '))?$/D';
        if (preg_match($pattern, $value, $m) !== 1) {
            return null;
        }
        $id = rawurldecode($m[2]);

        return $id === '' ? null : new self($m[1], $id, $m[3] ?? null);
    }

    /** Whether the value claims to be a token, well-formed or not. */
    public static function isToken(mixed $value): bool
    {
        return \is_string($value) && str_starts_with($value, self::PREFIX);
    }

    public function token(): string
    {
        $token = self::PREFIX . $this->provider . ':' . rawurlencode($this->id);

        return $this->fragment === null ? $token : $token . '#' . $this->fragment;
    }

    /** Provider and id: two tokens with one key link to the same target. */
    public function key(): string
    {
        return $this->provider . ':' . $this->id;
    }

    /** The resolved URL, its own fragment replaced by the token's. */
    public function url(string $resolved): string
    {
        if ($this->fragment === null) {
            return $resolved;
        }
        $hash = strpos($resolved, '#');

        return ($hash === false ? $resolved : substr($resolved, 0, $hash)) . '#' . $this->fragment;
    }
}
