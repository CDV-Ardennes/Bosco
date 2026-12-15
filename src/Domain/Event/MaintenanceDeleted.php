<?php
declare(strict_types=1);

namespace App\Domain\Event;

final readonly class MaintenanceDeleted extends LifecycleEvent
{
    public function action(): string
    {
        return 'maintenance.deleted';
    }
}
