<?php
declare(strict_types=1);

namespace App\Domain\InventoryBook;

use App\Domain\Model\Equipment;
use App\Domain\Model\EquipmentState;
use App\Domain\Model\EquipmentUnit;
use App\Domain\Model\Maintenance;
use App\Domain\Model\MaintenanceOperation;
use App\Domain\Model\ProcessingMode;
use App\Domain\Valuation\AssociationValuation;

/**
 * The printable inventory book of an association (issue #56): every equipment and unit that is not decommissioned,
 * by category. Planned items are in the book, but the totals are those of the valuation screen (ADR 0012), which
 * leaves them out.
 */
final readonly class InventoryBook
{
    public int $equipmentCount;

    /** The number of items in the book, planned items included. */
    public int $itemCount;

    /** True when a planned item is in the book: the totals leave it out. */
    public bool $hasPlannedItems;

    /**
     * @param list<CategorySection> $sections
     */
    private function __construct(public AssociationValuation $valuation, public array $sections)
    {
        $equipmentCount = $itemCount = 0;
        $hasPlannedItems = false;
        foreach ($sections as $section) {
            foreach ($section->entries as $entry) {
                ++$equipmentCount;
                $itemCount += $entry->itemCount;
                $hasPlannedItems = $hasPlannedItems || $entry->hasPlannedItems;
            }
        }
        $this->equipmentCount = $equipmentCount;
        $this->itemCount = $itemCount;
        $this->hasPlannedItems = $hasPlannedItems;
    }

    /**
     * @param list<Equipment>            $equipment    grouped by category and sorted by name: the book keeps this order
     * @param list<Maintenance>          $maintenances the latest maintenances of each equipment, the latest first
     * @param list<MaintenanceOperation> $planned      the planned operations, by date
     */
    public static function of(array $equipment, array $maintenances, array $planned): self
    {
        $valuation = AssociationValuation::of($equipment);
        $categoryValuations = $equipmentValuations = [];
        foreach ($valuation->categories as $categoryValuation) {
            $categoryValuations[(string) $categoryValuation->category->id] = $categoryValuation;
            foreach ($categoryValuation->rows as $row) {
                $equipmentValuations[(string) $row->equipment->id] = $row;
            }
        }

        $maintenancesByEquipment = $plannedByEquipment = [];
        foreach ($maintenances as $maintenance) {
            if (self::isInBook($maintenance->unit)) {
                $maintenancesByEquipment[(string) $maintenance->equipment->id][] = $maintenance;
            }
        }
        foreach ($planned as $operation) {
            if (self::isInBook($operation->unit)) {
                $plannedByEquipment[(string) $operation->equipment->id][] = $operation;
            }
        }

        $categories = $entries = [];
        foreach ($equipment as $item) {
            $units = array_values(array_filter($item->units(), self::isInBook(...)));
            if (!self::isEquipmentInBook($item, $units)) {
                continue;
            }
            $key = (string) $item->category->id;
            $categories[$key] ??= $item->category;
            $id = (string) $item->id;
            $entries[$key][] = new EquipmentEntry(
                $item,
                $units,
                $equipmentValuations[$id] ?? null,
                $maintenancesByEquipment[$id] ?? [],
                $plannedByEquipment[$id] ?? [],
            );
        }

        $sections = [];
        foreach ($categories as $key => $category) {
            $sections[] = new CategorySection($category, $categoryValuations[$key] ?? null, $entries[$key]);
        }

        return new self($valuation, $sections);
    }

    /**
     * A unit is in the book unless it is decommissioned. Null is the equipment itself.
     */
    private static function isInBook(?EquipmentUnit $unit): bool
    {
        return EquipmentState::Decommissioned !== $unit?->state;
    }

    /**
     * A pooled equipment has no state: it is left out when it has units and all of them are decommissioned.
     *
     * @param list<EquipmentUnit> $unitsInBook
     */
    private static function isEquipmentInBook(Equipment $equipment, array $unitsInBook): bool
    {
        if (ProcessingMode::Pooled === $equipment->category->processingMode) {
            return [] !== $unitsInBook || [] === $equipment->units();
        }

        return EquipmentState::Decommissioned !== $equipment->state;
    }
}
