<?php
declare(strict_types=1);

namespace App\Domain\Event;

use App\Domain\Model\Association;

/**
 * A change of state that an aggregate records (ADR 0013). Each event says what the audit log keeps of it.
 */
interface DomainEvent
{
    /**
     * Null for a change at the level of the platform, such as a change of a super admin.
     */
    public function association(): ?Association;

    /**
     * Dotted snake_case identifier, such as "equipment.transition_applied".
     */
    public function action(): string;

    /**
     * Snake_case name of the changed entity, such as "equipment_unit".
     */
    public function targetType(): string;

    /**
     * UUID of the changed entity.
     */
    public function targetId(): string;

    /**
     * What the mutation received, without the previous values. Never a secret, such as a password hash.
     *
     * @return array<string, mixed>
     */
    public function changes(): array;
}
