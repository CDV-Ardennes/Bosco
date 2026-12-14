<?php
declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Doctrine;

use App\Infrastructure\Doctrine\AfterCommit\AfterCommitQueue;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AfterCommitQueue::class)]
final class AfterCommitQueueTest extends TestCase
{
    public function testItRunsTheDeferredWorkOnceInOrder(): void
    {
        $queue = new AfterCommitQueue();
        $calls = [];
        $queue->defer(static function () use (&$calls): void {
            $calls[] = 'first';
        });
        $queue->defer(static function () use (&$calls): void {
            $calls[] = 'second';
        });

        $queue->run();
        $queue->run();

        self::assertSame(['first', 'second'], $calls);
    }

    public function testAResetDropsTheDeferredWork(): void
    {
        $queue = new AfterCommitQueue();
        $queue->defer(static function (): void {
            self::fail('The work runs after a reset.');
        });

        $queue->reset();
        $queue->run();

        $this->addToAssertionCount(1);
    }
}
