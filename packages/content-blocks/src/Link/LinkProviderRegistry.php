<?php

declare(strict_types=1);

namespace ContentBlocks\Link;

/**
 * The link providers by key, in tag priority order.
 */
final class LinkProviderRegistry
{
    /** @var array<string, LinkProviderInterface>|null */
    private ?array $providers = null;

    /** @param iterable<LinkProviderInterface> $sources */
    public function __construct(private readonly iterable $sources = [])
    {
    }

    /**
     * @throws \LogicException on two providers with one key, or a bad key
     *
     * @return array<string, LinkProviderInterface>
     */
    public function all(): array
    {
        if ($this->providers !== null) {
            return $this->providers;
        }
        $providers = [];
        foreach ($this->sources as $provider) {
            $key = $provider->getKey();
            if (preg_match('/^[a-z0-9_]+$/D', $key) !== 1) {
                throw new \LogicException(\sprintf('Link provider %s: the key "%s" must match [a-z0-9_]+.', $provider::class, $key));
            }
            if (isset($providers[$key])) {
                throw new \LogicException(\sprintf('Two link providers answer to "%s": %s and %s.', $key, $providers[$key]::class, $provider::class));
            }
            $providers[$key] = $provider;
        }

        return $this->providers = $providers;
    }

    public function get(string $key): ?LinkProviderInterface
    {
        return $this->all()[$key] ?? null;
    }

    public function isEmpty(): bool
    {
        return $this->all() === [];
    }
}
