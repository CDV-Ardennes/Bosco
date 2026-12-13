<?php
declare(strict_types=1);

namespace App\Domain\Event;

final readonly class EquipmentUnitChanged extends LifecycleEvent
{
    public function action(): string
    {
        return 'equipment_unit.changed';
    }
}
