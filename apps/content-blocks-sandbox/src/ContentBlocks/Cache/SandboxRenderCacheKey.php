<?php

declare(strict_types=1);

namespace App\ContentBlocks\Cache;

use ContentBlocks\Entity\ContentArea;
use ContentBlocks\Rendering\Cache\RenderCacheKeyPartInterface;
use ContentBlocks\Rendering\RenderContext;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * The sandbox's demo of RenderCacheKeyPartInterface. The instance keeps the
 * demo's renders apart from the suite's (same ids, other databases), and the
 * `cb_e2e_cache` cookie lets a spec read a fresh render: the immutability net
 * compares real renders, not a cached one.
 */
final class SandboxRenderCacheKey implements RenderCacheKeyPartInterface
{
    public function __construct(
        private readonly RequestStack $requestStack,
        private readonly string $instance = '',
    ) {
    }

    public function keyPart(ContentArea $area, RenderContext $context): string
    {
        $cookie = $this->requestStack->getCurrentRequest()?->cookies->get('cb_e2e_cache');

        return $this->instance . '|' . (\is_string($cookie) ? $cookie : '');
    }
}
