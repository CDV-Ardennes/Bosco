<?php
declare(strict_types=1);

namespace App\Application\Inventory;

/**
 * One unit of a pooled equipment in a row of an import.
 */
final readonly class EquipmentImportUnit
{
    /**
     * @param string|null          $state          the initial state, the state of the row by default
     * @param string|null          $statusComment  for a unit that starts out of service, the comment of the row by default
     * @param int|null             $priceAtArrival in euro cents, null to take the price of the equipment
     * @param array<string, mixed> $attributes     the values that replace the ones of the equipment, by attribute name
     * @param string|null          $location       the name of a location, null to take the one of the equipment
     * @param string|null          $locationDetail where the unit is in its location
     */
    public function __construct(
        public string $label,
        public ?string $state = null,
        public ?string $notes = null,
        public ?int $priceAtArrival = null,
        public ?string $statusComment = null,
        public array $attributes = [],
        public ?string $location = null,
        public ?string $locationDetail = null,
    ) {
    }
}
