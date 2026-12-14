<?php
declare(strict_types=1);

namespace App\Application\Inventory;

/**
 * One row of an import, as the client sends it. ImportEquipment parses the values, so that it can report the errors
 * of each row.
 */
final readonly class EquipmentImportRow
{
    /**
     * @param string|null  $inventoryEntryDate Y-m-d, today by default
     * @param string|null  $state              the initial state, in_service by default: of the equipment, or of the units
     *                                         of a pooled equipment
     * @param int|null     $quantity           required for the quantity mode
     * @param string|null  $serialNumber       for the individual mode
     * @param list<string> $unitLabels         the units of a pooled equipment
     * @param int|null     $purchaseValue      in euro cents
     */
    public function __construct(
        public string $categoryId,
        public string $name,
        public ?string $inventoryEntryDate = null,
        public ?string $state = null,
        public ?int $quantity = null,
        public ?string $serialNumber = null,
        public array $unitLabels = [],
        public ?string $location = null,
        public ?string $internalReference = null,
        public ?string $notes = null,
        public ?int $purchaseValue = null,
        public ?string $manufacturingYear = null,
    ) {
    }
}
