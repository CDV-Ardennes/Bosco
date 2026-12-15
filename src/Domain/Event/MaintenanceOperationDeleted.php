<?php
declare(strict_types=1);

namespace App\Domain\Event;

final readonly class MaintenanceOperationDeleted extends LifecycleEvent
{
    public function action(): string
    {
        return 'maintenance_operation.deleted';
    }
}
