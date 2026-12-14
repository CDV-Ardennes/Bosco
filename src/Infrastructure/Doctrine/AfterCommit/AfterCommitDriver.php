<?php
declare(strict_types=1);

namespace App\Infrastructure\Doctrine\AfterCommit;

use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Connection;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;

final class AfterCommitDriver extends AbstractDriverMiddleware
{
    public function __construct(Driver $driver, private readonly AfterCommitQueue $queue)
    {
        parent::__construct($driver);
    }

    public function connect(#[\SensitiveParameter] array $params): Connection
    {
        return new AfterCommitConnection(parent::connect($params), $this->queue);
    }
}
