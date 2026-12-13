<?php
declare(strict_types=1);

namespace App\Domain\Event;

use App\Domain\Model\Association;
use App\Domain\Model\EquipmentUnit;

abstract readonly class EquipmentUnitEvent implements DomainEvent
{
    public function __construct(public EquipmentUnit $unit)
    {
    }

    public function association(): ?Association
    {
        return $this->unit->equipment->association;
    }

    public function targetType(): string
    {
        return 'equipment_unit';
    }

    public function targetId(): string
    {
        return (string) $this->unit->id;
    }
}
