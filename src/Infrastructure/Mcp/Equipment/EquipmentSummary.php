<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Equipment;

use App\Domain\Model\Equipment;

final readonly class EquipmentSummary
{
    /**
     * @param array<string, int> $unitsByState the number of units in each state, for the pooled mode
     */
    public function __construct(
        public string $id,
        public string $name,
        public string $categoryId,
        public string $categoryName,
        public string $processingMode,
        /** null for the pooled mode: each unit has its state */
        public ?string $state,
        /** why the equipment is out of service or in maintenance */
        public ?string $statusComment,
        /** for the quantity mode */
        public ?int $quantity,
        public ?string $serialNumber,
        public ?string $internalReference,
        /** the name of the location; in the pooled mode, a unit can be in another one, see get_equipment */
        public ?string $location,
        /** where the equipment is in its location */
        public ?string $locationDetail,
        public int $unitCount,
        public array $unitsByState,
    ) {
    }

    public static function fromEquipment(Equipment $equipment): self
    {
        $units = $equipment->units();
        $unitsByState = [];
        foreach ($units as $unit) {
            $unitsByState[$unit->state->value] = ($unitsByState[$unit->state->value] ?? 0) + 1;
        }
        ksort($unitsByState);

        return new self(
            (string) $equipment->id,
            $equipment->name,
            (string) $equipment->category->id,
            $equipment->category->name,
            $equipment->category->processingMode->value,
            $equipment->state?->value,
            $equipment->statusComment,
            $equipment->quantity,
            $equipment->serialNumber,
            $equipment->internalReference,
            $equipment->storageLocation?->name,
            $equipment->locationDetail,
            \count($units),
            $unitsByState,
        );
    }
}
