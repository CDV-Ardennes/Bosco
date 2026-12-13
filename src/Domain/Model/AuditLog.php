<?php
declare(strict_types=1);

namespace App\Domain\Model;

use App\Domain\Event\LifecycleEvent;
use App\Domain\ValueObject\Id\AuditLogId;
use Doctrine\ORM\Mapping\Column;
use Doctrine\ORM\Mapping\Entity;
use Doctrine\ORM\Mapping\Id;
use Doctrine\ORM\Mapping\Index;
use Doctrine\ORM\Mapping\JoinColumn;
use Doctrine\ORM\Mapping\ManyToOne;
use Doctrine\ORM\Mapping\Table;

/**
 * An entry of the audit log: one creation, change or deletion, who made it and what changed (ADR 0013).
 *
 * An entry never changes, so it has no updatedAt. Deleting an association deletes its entries.
 */
#[Entity(readOnly: true)]
#[Table(name: 'audit_log')]
#[Index(name: 'audit_log_association', columns: ['association_id', 'occurred_at'])]
final readonly class AuditLog
{
    #[Id]
    #[Column(type: 'audit_log_id')]
    public AuditLogId $id;

    /** Null for a change at the level of the platform. */
    #[ManyToOne(targetEntity: Association::class)]
    #[JoinColumn(name: 'association_id', nullable: true, onDelete: 'CASCADE')]
    public ?Association $association;

    /** Null for a console command, a fixture or a worker, or after the user is deleted. */
    #[ManyToOne(targetEntity: User::class)]
    #[JoinColumn(name: 'actor_id', nullable: true, onDelete: 'SET NULL')]
    public ?User $actor;

    #[Column(length: 100)]
    public string $action;

    #[Column(length: 50)]
    public string $targetType;

    /** No foreign key: the target can be deleted, and its entries stay. */
    #[Column(type: 'guid')]
    public string $targetId;

    /** @var array<string, mixed> */
    #[Column(type: 'json', options: ['jsonb' => true])]
    public array $changes;

    #[Column(type: 'datetime_immutable')]
    public \DateTimeImmutable $occurredAt;

    /**
     * @param array<string, mixed> $changes
     */
    private function __construct(
        ?Association $association,
        ?User $actor,
        string $action,
        string $targetType,
        string $targetId,
        array $changes,
        \DateTimeImmutable $occurredAt,
    ) {
        $this->id = AuditLogId::create();
        $this->association = $association;
        $this->actor = $actor;
        $this->action = $action;
        $this->targetType = $targetType;
        $this->targetId = $targetId;
        $this->changes = $changes;
        $this->occurredAt = $occurredAt;
    }

    public static function record(LifecycleEvent $event): self
    {
        return new self(
            $event->association,
            $event->actor,
            $event->action(),
            $event->targetType(),
            $event->targetId,
            $event->changes,
            $event->occurredAt,
        );
    }
}
