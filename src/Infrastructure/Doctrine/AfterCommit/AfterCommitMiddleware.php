<?php
declare(strict_types=1);

namespace App\Infrastructure\Doctrine\AfterCommit;

use Doctrine\Bundle\DoctrineBundle\Attribute\AsMiddleware;
use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Middleware;

/**
 * Hooks the commit and the rollback of the driver. DBAL calls them for the outermost transaction only: a nested
 * transaction is a savepoint. So the queue runs after the real commit, for a flush and for the TransactionRunner.
 */
#[AsMiddleware]
final readonly class AfterCommitMiddleware implements Middleware
{
    public function __construct(private AfterCommitQueue $queue)
    {
    }

    public function wrap(Driver $driver): Driver
    {
        return new AfterCommitDriver($driver, $this->queue);
    }
}
