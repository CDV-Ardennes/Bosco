<?php
declare(strict_types=1);

namespace App\Infrastructure\Doctrine;

use App\Domain\Service\TransactionRunner;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

/**
 * The repositories flush inside the transaction. When the operation throws, the transaction is rolled back and the
 * entity manager is closed, as Doctrine does with wrapInTransaction().
 */
#[AsAlias(TransactionRunner::class)]
final readonly class DoctrineTransactionRunner implements TransactionRunner
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function run(callable $operation): mixed
    {
        return $this->em->wrapInTransaction(static fn (): mixed => $operation());
    }
}
