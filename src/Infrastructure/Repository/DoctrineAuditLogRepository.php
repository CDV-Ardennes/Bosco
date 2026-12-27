<?php
declare(strict_types=1);

namespace App\Infrastructure\Repository;

use App\Domain\Model\AuditLog;
use App\Domain\Repository\AuditLogRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

#[AsAlias(AuditLogRepository::class)]
final readonly class DoctrineAuditLogRepository implements AuditLogRepository
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    /**
     * Called from the onFlush listener (Infrastructure/Doctrine/LifecycleEventListener), where flush() is not allowed.
     * The change set must be computed by hand for an entity persisted during onFlush.
     *
     * @see https://www.doctrine-project.org/projects/doctrine-orm/en/3.5/reference/events.html#onflush
     */
    public function add(AuditLog $entry): void
    {
        $this->em->persist($entry);
        $this->em->getUnitOfWork()->computeChangeSet($this->em->getClassMetadata(AuditLog::class), $entry);
    }

    public function save(AuditLog $entry): void
    {
        $this->em->persist($entry);
        $this->em->flush();
    }
}
