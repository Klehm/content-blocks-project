<?php

declare(strict_types=1);

namespace App\Doctrine;

use Symfony\Contracts\Service\ResetInterface;

/**
 * The tally {@see E2eQueryCounter} keeps: its own service, since Doctrine
 * clones a middleware for each connection.
 */
final class E2eQueryCount implements ResetInterface
{
    private int $count = 0;

    public function tick(): void
    {
        ++$this->count;
    }

    public function count(): int
    {
        return $this->count;
    }

    public function reset(): void
    {
        $this->count = 0;
    }
}
