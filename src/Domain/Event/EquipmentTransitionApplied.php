<?php
declare(strict_types=1);

namespace App\Domain\Event;

use App\Domain\Model\Equipment;

final readonly class EquipmentTransitionApplied extends EquipmentEvent
{
    public function __construct(Equipment $equipment, public string $transition)
    {
        parent::__construct($equipment);
    }

    public function action(): string
    {
        return 'equipment.transition_applied';
    }

    public function changes(): array
    {
        return ['transition' => $this->transition];
    }
}
