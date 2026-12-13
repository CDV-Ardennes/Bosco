<?php
declare(strict_types=1);

namespace App\Domain\Event;

final readonly class EquipmentChanged extends LifecycleEvent
{
    public function action(): string
    {
        return 'equipment.changed';
    }
}
