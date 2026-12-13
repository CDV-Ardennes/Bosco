<?php
declare(strict_types=1);

namespace App\Domain\Event;

use App\Domain\Model\EquipmentUnit;

final readonly class EquipmentUnitTransitionApplied extends EquipmentUnitEvent
{
    public function __construct(EquipmentUnit $unit, public string $transition)
    {
        parent::__construct($unit);
    }

    public function action(): string
    {
        return 'equipment_unit.transition_applied';
    }

    public function changes(): array
    {
        return [
            'equipment_id' => (string) $this->unit->equipment->id,
            'transition' => $this->transition,
        ];
    }
}
