<?php
declare(strict_types=1);

namespace App\Domain\Event;

final readonly class InventorySheetCreated extends LifecycleEvent
{
    public function action(): string
    {
        return 'inventory_sheet.created';
    }
}
