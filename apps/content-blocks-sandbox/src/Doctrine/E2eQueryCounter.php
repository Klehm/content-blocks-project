<?php

declare(strict_types=1);

namespace App\Doctrine;

use Doctrine\Bundle\DoctrineBundle\Attribute\AsMiddleware;
use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Connection;
use Doctrine\DBAL\Driver\Middleware;
use Doctrine\DBAL\Driver\Middleware\AbstractConnectionMiddleware;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;
use Doctrine\DBAL\Driver\Middleware\AbstractStatementMiddleware;
use Doctrine\DBAL\Driver\Result;
use Doctrine\DBAL\Driver\Statement;

/**
 * Counts the SQL statements a request runs, for the e2e suite to pin that a
 * page costs the same number of queries whatever its size.
 */
#[AsMiddleware]
final class E2eQueryCounter implements Middleware
{
    public function __construct(private readonly E2eQueryCount $count)
    {
    }

    public function wrap(Driver $driver): Driver
    {
        $tick = $this->count->tick(...);

        return new class ($driver, $tick) extends AbstractDriverMiddleware {
            public function __construct(Driver $driver, private readonly \Closure $tick)
            {
                parent::__construct($driver);
            }

            public function connect(array $params): Connection
            {
                return new class (parent::connect($params), $this->tick) extends AbstractConnectionMiddleware {
                    public function __construct(Connection $connection, private readonly \Closure $tick)
                    {
                        parent::__construct($connection);
                    }

                    public function prepare(string $sql): Statement
                    {
                        $tick = $this->tick;

                        return new class (parent::prepare($sql), $tick) extends AbstractStatementMiddleware {
                            public function __construct(Statement $statement, private readonly \Closure $tick)
                            {
                                parent::__construct($statement);
                            }

                            public function execute(): Result
                            {
                                ($this->tick)();

                                return parent::execute();
                            }
                        };
                    }

                    public function query(string $sql): Result
                    {
                        ($this->tick)();

                        return parent::query($sql);
                    }

                    public function exec(string $sql): int|string
                    {
                        ($this->tick)();

                        return parent::exec($sql);
                    }
                };
            }
        };
    }
}
