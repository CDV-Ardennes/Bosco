<?php
declare(strict_types=1);

namespace App\Tests\Integration\Infrastructure\Doctrine;

use App\Infrastructure\Doctrine\AfterCommit\AfterCommitConnection;
use App\Infrastructure\Doctrine\AfterCommit\AfterCommitMiddleware;
use App\Infrastructure\Doctrine\AfterCommit\AfterCommitQueue;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * These tests open their own transactions: the work runs after the commit of the outermost one only.
 */
#[CoversClass(AfterCommitMiddleware::class)]
#[CoversClass(AfterCommitConnection::class)]
final class AfterCommitMiddlewareTest extends KernelTestCase
{
    private Connection $connection;
    private AfterCommitQueue $queue;
    private int $runs = 0;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->connection = self::getContainer()->get(EntityManagerInterface::class)->getConnection();
        $this->queue = self::getContainer()->get(AfterCommitQueue::class);
    }

    public function testTheWorkRunsAfterTheCommit(): void
    {
        $this->connection->beginTransaction();
        $this->defer();
        self::assertSame(0, $this->runs);

        $this->connection->commit();

        self::assertSame(1, $this->runs);
    }

    public function testTheWorkWaitsForTheCommitOfTheOutermostTransaction(): void
    {
        $this->connection->beginTransaction();
        $this->connection->beginTransaction();
        $this->defer();
        $this->connection->commit();
        self::assertSame(0, $this->runs);

        $this->connection->commit();

        self::assertSame(1, $this->runs);
    }

    public function testARollbackDropsTheWork(): void
    {
        $this->connection->beginTransaction();
        $this->defer();
        $this->connection->rollBack();

        $this->connection->beginTransaction();
        $this->connection->commit();

        self::assertSame(0, $this->runs);
    }

    private function defer(): void
    {
        $this->queue->defer(function (): void {
            ++$this->runs;
        });
    }
}
