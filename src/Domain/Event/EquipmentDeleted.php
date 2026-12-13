<?php
declare(strict_types=1);

namespace App\Domain\Event;

final readonly class EquipmentDeleted extends LifecycleEvent
{
    public function action(): string
    {
        return 'equipment.deleted';
    }
}
