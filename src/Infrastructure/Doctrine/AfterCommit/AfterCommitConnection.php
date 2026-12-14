<?php
declare(strict_types=1);

namespace App\Infrastructure\Doctrine\AfterCommit;

use Doctrine\DBAL\Driver\Connection;
use Doctrine\DBAL\Driver\Middleware\AbstractConnectionMiddleware;

final class AfterCommitConnection extends AbstractConnectionMiddleware
{
    public function __construct(Connection $connection, private readonly AfterCommitQueue $queue)
    {
        parent::__construct($connection);
    }

    public function commit(): void
    {
        parent::commit();
        $this->queue->run();
    }

    public function rollBack(): void
    {
        $this->queue->reset();
        parent::rollBack();
    }
}
