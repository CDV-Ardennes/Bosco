<?php
declare(strict_types=1);

namespace App\Domain\Model;

use App\Domain\Event\RecordedEvent;
use App\Domain\ValueObject\Id\AuditLogId;
use Doctrine\ORM\Mapping\Column;
use Doctrine\ORM\Mapping\Entity;
use Doctrine\ORM\Mapping\Id;
use Doctrine\ORM\Mapping\Index;
use Doctrine\ORM\Mapping\JoinColumn;
use Doctrine\ORM\Mapping\ManyToOne;
use Doctrine\ORM\Mapping\Table;

/**
 * An entry of the audit log: one mutation, who made it and what it received (ADR 0013).
 *
 * An entry never changes, so it has no updatedAt. Deleting an association deletes its entries.
 */
#[Entity(readOnly: true)]
#[Table(name: 'audit_log')]
#[Index(name: 'audit_log_association', columns: ['association_id', 'occurred_at'])]
class AuditLog
{
    #[Id]
    #[Column(type: 'audit_log_id')]
    public private(set) AuditLogId $id;

    /** Null for a change at the level of the platform. */
    #[ManyToOne(targetEntity: Association::class)]
    #[JoinColumn(name: 'association_id', nullable: true, onDelete: 'CASCADE')]
    public private(set) ?Association $association;

    /** Null for a console command, a fixture or a worker, or after the user is deleted. */
    #[ManyToOne(targetEntity: User::class)]
    #[JoinColumn(name: 'actor_id', nullable: true, onDelete: 'SET NULL')]
    public private(set) ?User $actor;

    #[Column(length: 100)]
    public private(set) string $action;

    #[Column(length: 50)]
    public private(set) string $targetType;

    /** No foreign key: the target can be deleted, and its entries stay. */
    #[Column(type: 'guid')]
    public private(set) string $targetId;

    /** @var array<string, mixed> */
    #[Column(type: 'json', options: ['jsonb' => true])]
    public private(set) array $changes;

    #[Column(type: 'datetime_immutable')]
    public private(set) \DateTimeImmutable $occurredAt;

    private function __construct()
    {
    }

    public static function record(RecordedEvent $recorded): self
    {
        $entry = new self();
        $entry->id = AuditLogId::create();
        $entry->association = $recorded->event->association();
        $entry->actor = $recorded->actor;
        $entry->action = $recorded->event->action();
        $entry->targetType = $recorded->event->targetType();
        $entry->targetId = $recorded->event->targetId();
        $entry->changes = $recorded->event->changes();
        $entry->occurredAt = $recorded->occurredAt;

        return $entry;
    }
}
