<?php

declare(strict_types=1);

namespace ContentBlocks\Link;

use Psr\Log\LoggerInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Resolves references through their providers, one batch per provider, each
 * answer kept for the request.
 *
 * @see docs/internals/links.md#one-batch-per-page
 */
final class LinkResolver implements ResetInterface
{
    /** @var array<string, ResolvedLink|null> keyed by scope + reference key */
    private array $resolved = [];

    /** @var array<string, true> */
    private array $warmed = [];

    public function __construct(
        private readonly LinkProviderRegistry $providers = new LinkProviderRegistry(),
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    /**
     * @param list<LinkReference> $references
     *
     * @return array<string, ResolvedLink|null> by {@see LinkReference::key()}
     */
    public function resolve(array $references, LinkContext $context): array
    {
        $scope = self::scope($context);
        $missing = [];
        foreach ($references as $reference) {
            if (!\array_key_exists($scope . $reference->key(), $this->resolved)) {
                $missing[$reference->provider][$reference->id] = $reference->id;
            }
        }

        foreach ($missing as $provider => $ids) {
            $ids = array_values($ids);
            $found = $this->fetch((string) $provider, $ids, $context);
            foreach ($ids as $id) {
                $link = $found[$id] ?? null;
                $this->resolved[$scope . $provider . ':' . $id] = $link instanceof ResolvedLink ? $link : null;
            }
        }

        $result = [];
        foreach ($references as $reference) {
            $result[$reference->key()] = $this->resolved[$scope . $reference->key()];
        }

        return $result;
    }

    public function resolveOne(LinkReference $reference, LinkContext $context): ?ResolvedLink
    {
        return $this->resolve([$reference], $context)[$reference->key()];
    }

    /**
     * Resolves what $collect returns, once per $key and scope: a whole page
     * before its first block, so its blocks cost one batch.
     *
     * @param callable(): list<LinkReference> $collect
     */
    public function warm(string $key, callable $collect, LinkContext $context): void
    {
        $key = self::scope($context) . $key;
        if (isset($this->warmed[$key])) {
            return;
        }
        $this->warmed[$key] = true;
        $references = $collect();
        if ($references !== []) {
            $this->resolve($references, $context);
        }
    }

    public function reset(): void
    {
        $this->resolved = [];
        $this->warmed = [];
    }

    /**
     * A provider that throws costs its links, never the page.
     *
     * @param list<string> $ids
     *
     * @return array<array-key, mixed>
     */
    private function fetch(string $key, array $ids, LinkContext $context): array
    {
        $provider = $this->providers->get($key);
        if ($provider === null) {
            return [];
        }
        try {
            return $provider->resolveMany($ids, $context);
        } catch (\Throwable $e) {
            $this->logger?->error('Link provider "{provider}" failed: {message}', [
                'provider' => $key,
                'message' => $e->getMessage(),
                'exception' => $e,
            ]);

            return [];
        }
    }

    private static function scope(LinkContext $context): string
    {
        return $context->mode->value . '|' . ($context->locale ?? '') . '|';
    }
}
