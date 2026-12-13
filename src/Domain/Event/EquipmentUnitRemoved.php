<?php
declare(strict_types=1);

namespace App\Domain\Event;

final readonly class EquipmentUnitRemoved extends EquipmentUnitEvent
{
    public function action(): string
    {
        return 'equipment_unit.removed';
    }

    public function changes(): array
    {
        return [
            'equipment_id' => (string) $this->unit->equipment->id,
            'label' => $this->unit->label,
        ];
    }
}
