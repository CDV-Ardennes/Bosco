<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Inventory;

use App\Domain\Model\Inventory;
use App\Domain\Model\ProcessingMode;
use App\Infrastructure\Mcp\Equipment\UnitView;

final readonly class InventoryView
{
    /**
     * @param list<SheetView> $sheets         the sheets already recorded, drafts and validated
     * @param list<UnitView>  $remainingUnits the units of a pooled equipment that have no sheet yet
     */
    public function __construct(
        public string $inventoryId,
        /** the page of the session, where an admin closes it */
        public string $url,
        /** in_progress or closed */
        public string $status,
        public string $equipmentId,
        public string $equipmentName,
        public string $processingMode,
        /** the state of the equipment, for the quantity and individual modes */
        public ?string $currentState,
        /** the recorded quantity, for the quantity mode */
        public ?int $currentQuantity,
        public array $sheets,
        public array $remainingUnits,
        /** whether every item has a sheet */
        public bool $complete,
    ) {
    }

    public static function fromInventory(Inventory $inventory, string $url): self
    {
        $equipment = $inventory->equipment;
        $remainingUnits = $inventory->remainingUnits();
        $sheets = $inventory->sheets();

        return new self(
            (string) $inventory->id,
            $url,
            $inventory->status->value,
            (string) $equipment->id,
            $equipment->name,
            $equipment->category->processingMode->value,
            $equipment->state?->value,
            $equipment->quantity,
            array_map(SheetView::fromSheet(...), $sheets),
            array_map(UnitView::fromUnit(...), $remainingUnits),
            ProcessingMode::Pooled === $equipment->category->processingMode ? [] === $remainingUnits : [] !== $sheets,
        );
    }
}
