<?php
declare(strict_types=1);

namespace App\Domain\Event;

use App\Domain\Model\Association;
use App\Domain\Model\User;

/**
 * The creation, change or deletion of an entity, as Doctrine saves it (ADR 0013). The infrastructure creates these
 * events during the flush: the entities don't record them.
 */
abstract readonly class LifecycleEvent
{
    /**
     * @param Association|null     $association  null for an entity of the platform, such as a super admin
     * @param string               $targetId     UUID of the created, changed or deleted entity
     * @param array<string, mixed> $changes      by column name: the values for a creation, [old, new] for a change,
     *                                           a label for a deletion. Never a token hash.
     * @param User|null            $actor        the logged-in user, null for a console command, a fixture or a worker
     * @param string|null          $parentId     UUID of the parent of a child entity: the inventory of a sheet, the
     *                                           equipment of a unit (ADR 0022). Null for an aggregate root.
     * @param User|null            $impersonator the super admin who is logged in as the actor (ADR 0036), or null
     */
    public function __construct(
        public ?Association $association,
        public string $targetId,
        public array $changes,
        public ?User $actor,
        public \DateTimeImmutable $occurredAt,
        public ?string $parentId = null,
        public ?User $impersonator = null,
    ) {
    }

    /**
     * Dotted snake_case identifier, such as "equipment_unit.changed", built from the name of the class,
     * EquipmentUnitChanged.
     */
    public function action(): string
    {
        preg_match('/^(.+)(Created|Changed|Deleted)$/', new \ReflectionClass($this)->getShortName(), $parts);

        return strtolower((string) preg_replace('/(?<!^)[A-Z]/', '_$0', $parts[1] ?? '')).'.'.strtolower($parts[2] ?? '');
    }

    /**
     * Snake_case name of the entity, such as "equipment_unit".
     */
    public function targetType(): string
    {
        return strstr($this->action(), '.', true) ?: $this->action();
    }
}
