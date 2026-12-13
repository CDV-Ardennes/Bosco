<?php
declare(strict_types=1);

namespace App\Domain\Event;

final readonly class InventoryDeleted extends LifecycleEvent
{
    public function action(): string
    {
        return 'inventory.deleted';
    }
}
