<?php
declare(strict_types=1);

namespace App\Domain\InventoryBook;

use App\Domain\Model\Equipment;
use App\Domain\Model\EquipmentState;
use App\Domain\Model\EquipmentUnit;
use App\Domain\Model\Maintenance;
use App\Domain\Model\MaintenanceOperation;
use App\Domain\Model\ProcessingMode;
use App\Domain\Valuation\EquipmentValuation;

/**
 * One equipment of the inventory book, with its units that are not decommissioned, its latest maintenances and its
 * planned operations.
 */
final readonly class EquipmentEntry
{
    /** The number of items in the book: 1 for the Individual mode, the quantity, or the number of units. */
    public int $itemCount;

    /** True when a planned item is in the book: the totals leave it out. */
    public bool $hasPlannedItems;

    /**
     * @param list<EquipmentUnit>        $units        sorted by label
     * @param EquipmentValuation|null    $valuation    null when no item of the equipment counts in the totals
     * @param list<Maintenance>          $maintenances the latest first
     * @param list<MaintenanceOperation> $planned      by date
     */
    public function __construct(
        public Equipment $equipment,
        public array $units,
        public ?EquipmentValuation $valuation,
        public array $maintenances,
        public array $planned,
    ) {
        $this->itemCount = match ($equipment->category->processingMode) {
            ProcessingMode::Individual => 1,
            ProcessingMode::Quantity => $equipment->quantity ?? 0,
            ProcessingMode::Pooled => \count($units),
        };
        $this->hasPlannedItems = ProcessingMode::Pooled === $equipment->category->processingMode
            ? [] !== array_filter($units, static fn (EquipmentUnit $unit): bool => EquipmentState::Planned === $unit->state)
            : EquipmentState::Planned === $equipment->state;
    }
}
