<?php
declare(strict_types=1);

namespace App\Domain\Event;

final readonly class MaintenanceChanged extends LifecycleEvent
{
    public function action(): string
    {
        return 'maintenance.changed';
    }
}
