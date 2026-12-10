<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Doctrine\E2eQueryCount;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

/**
 * Says in `X-E2e-Query-Count` how many SQL statements the request ran, so
 * `render-query-count.spec.js` can pin the N+1 away. Debug only.
 */
final class E2eQueryCountListener
{
    public const HEADER = 'X-E2e-Query-Count';

    private int $start = 0;

    public function __construct(
        private readonly E2eQueryCount $counter,
        #[Autowire('%kernel.debug%')]
        private readonly bool $debug,
    ) {
    }

    #[AsEventListener(priority: 4096)]
    public function onRequest(RequestEvent $event): void
    {
        if ($event->isMainRequest()) {
            $this->start = $this->counter->count();
        }
    }

    #[AsEventListener(priority: -4096)]
    public function onResponse(ResponseEvent $event): void
    {
        if ($this->debug && $event->isMainRequest()) {
            $event->getResponse()->headers->set(self::HEADER, (string) ($this->counter->count() - $this->start));
        }
    }
}
