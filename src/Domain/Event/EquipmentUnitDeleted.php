<?php
declare(strict_types=1);

namespace App\Domain\Event;

final readonly class EquipmentUnitDeleted extends LifecycleEvent
{
    public function action(): string
    {
        return 'equipment_unit.deleted';
    }
}
