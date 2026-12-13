<?php
declare(strict_types=1);

namespace App\Domain\Event;

final readonly class InventorySheetDeleted extends LifecycleEvent
{
    public function action(): string
    {
        return 'inventory_sheet.deleted';
    }
}
