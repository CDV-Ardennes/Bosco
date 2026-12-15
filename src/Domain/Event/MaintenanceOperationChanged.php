<?php
declare(strict_types=1);

namespace App\Domain\Event;

final readonly class MaintenanceOperationChanged extends LifecycleEvent
{
    public function action(): string
    {
        return 'maintenance_operation.changed';
    }
}
