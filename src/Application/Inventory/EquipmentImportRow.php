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
     * @param string|null               $inventoryEntryDate        Y-m-d, today by default
     * @param string|null               $state                     the initial state, in_service by default: of the equipment, or of
     *                                                             the units of a pooled equipment that have no state
     * @param string|null               $statusComment             for a state that accepts one: out_of_service
     * @param int|null                  $quantity                  required for the quantity mode
     * @param string|null               $serialNumber              for the individual mode
     * @param list<EquipmentImportUnit> $units                     the units of a pooled equipment
     * @param string|null               $location                  the name of a location, created when the association doesn't have it
     * @param string|null               $locationDetail            where the equipment is in its location, such as « Rack 01 »
     * @param int|null                  $priceAtArrival            in euro cents
     * @param string|null               $yearlyDecrease            a percentage from 0 to 100, with at most two decimals
     * @param int|null                  $estimatedReplacementPrice in euro cents
     * @param array<string, mixed>      $attributes                the values of the equipment, by attribute name of the category
     */
    public function __construct(
        public string $categoryId,
        public string $name,
        public ?string $inventoryEntryDate = null,
        public ?string $state = null,
        public ?string $statusComment = null,
        public ?int $quantity = null,
        public ?string $serialNumber = null,
        public array $units = [],
        public ?string $location = null,
        public ?string $locationDetail = null,
        public ?string $internalReference = null,
        public ?string $notes = null,
        public ?int $priceAtArrival = null,
        public ?string $manufacturingYear = null,
        public ?string $yearlyDecrease = null,
        public ?int $estimatedReplacementPrice = null,
        public array $attributes = [],
    ) {
    }
}
