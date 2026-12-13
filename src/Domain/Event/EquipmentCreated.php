<?php
declare(strict_types=1);

namespace App\Domain\Event;

use App\Domain\Model\Equipment;

final readonly class EquipmentCreated extends EquipmentEvent
{
    /** @var array<string, mixed> */
    private array $values;

    public function __construct(Equipment $equipment)
    {
        parent::__construct($equipment);
        // The values at the time of the change, not at the time of the save.
        $this->values = [
            'category_id' => (string) $this->equipment->category->id,
            'processing_mode' => $this->equipment->category->processingMode->value,
            'name' => $this->equipment->name,
            'inventory_entry_date' => $this->equipment->inventoryEntryDate->format('Y-m-d'),
            'manufacturing_year' => $this->equipment->manufacturingYear?->value,
            'notes' => $this->equipment->notes,
            'location' => $this->equipment->location,
            'internal_reference' => $this->equipment->internalReference,
            'purchase_value' => $this->equipment->purchaseValue,
            'quantity' => $this->equipment->quantity,
            'serial_number' => $this->equipment->serialNumber,
            'state' => $this->equipment->state?->value,
        ];
    }

    public function action(): string
    {
        return 'equipment.created';
    }

    public function changes(): array
    {
        return $this->values;
    }
}
