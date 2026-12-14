<?php
declare(strict_types=1);

namespace App\Infrastructure\Doctrine\AfterCommit;

use Symfony\Contracts\Service\ResetInterface;

/**
 * Work that waits for the commit of the current database transaction (ADR 0022). AfterCommitConnection runs it after
 * the commit of the outermost transaction, and drops it after a rollback. Work deferred outside a transaction waits
 * for the next commit.
 */
final class AfterCommitQueue implements ResetInterface
{
    /** @var list<\Closure(): void> */
    private array $callbacks = [];

    /**
     * @param \Closure(): void $callback
     */
    public function defer(\Closure $callback): void
    {
        $this->callbacks[] = $callback;
    }

    public function run(): void
    {
        $callbacks = $this->callbacks;
        $this->callbacks = [];
        foreach ($callbacks as $callback) {
            $callback();
        }
    }

    public function reset(): void
    {
        $this->callbacks = [];
    }
}
