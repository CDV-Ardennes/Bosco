<?php
declare(strict_types=1);

namespace App\Domain\Event;

use App\Domain\Model\Association;
use App\Domain\Model\Equipment;

abstract readonly class EquipmentEvent implements DomainEvent
{
    public function __construct(public Equipment $equipment)
    {
    }

    public function association(): ?Association
    {
        return $this->equipment->association;
    }

    public function targetType(): string
    {
        return 'equipment';
    }

    public function targetId(): string
    {
        return (string) $this->equipment->id;
    }
}
