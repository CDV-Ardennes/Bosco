<?php
declare(strict_types=1);

namespace App\Domain\Event;

use App\Domain\Model\EquipmentUnit;

final readonly class EquipmentUnitAdded extends EquipmentUnitEvent
{
    /** @var array<string, mixed> */
    private array $values;

    public function __construct(EquipmentUnit $unit)
    {
        parent::__construct($unit);
        // The values at the time of the change, not at the time of the save.
        $this->values = [
            'equipment_id' => (string) $this->unit->equipment->id,
            'label' => $this->unit->label,
            'state' => $this->unit->state->value,
        ];
    }

    public function action(): string
    {
        return 'equipment_unit.added';
    }

    public function changes(): array
    {
        return $this->values;
    }
}
