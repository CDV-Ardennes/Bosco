<?php
declare(strict_types=1);

namespace App\Domain\Service;

/**
 * Runs a change of several aggregates in one transaction (ADR 0014): every save of the callable is written, or none.
 */
interface TransactionRunner
{
    /**
     * @template T
     *
     * @param callable(): T $operation
     *
     * @return T
     */
    public function run(callable $operation): mixed;
}
