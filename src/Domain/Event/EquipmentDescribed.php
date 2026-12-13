<?php
declare(strict_types=1);

namespace App\Domain\Event;

use App\Domain\Model\Equipment;
use App\Domain\ValueObject\EquipmentDetails;

final readonly class EquipmentDescribed extends EquipmentEvent
{
    public function __construct(Equipment $equipment, public EquipmentDetails $details)
    {
        parent::__construct($equipment);
    }

    public function action(): string
    {
        return 'equipment.described';
    }

    public function changes(): array
    {
        return [
            'name' => $this->details->name,
            'inventory_entry_date' => $this->details->inventoryEntryDate->format('Y-m-d'),
            'manufacturing_year' => $this->details->manufacturingYear?->value,
            'notes' => $this->details->notes,
            'location' => $this->details->location,
            'internal_reference' => $this->details->internalReference,
            'purchase_value' => $this->details->purchaseValue,
        ];
    }
}
