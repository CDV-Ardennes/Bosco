<?php
declare(strict_types=1);

namespace App\Domain\Event;

use App\Domain\Model\Equipment;

final readonly class EquipmentQuantityChanged extends EquipmentEvent
{
    public function __construct(Equipment $equipment, public int $quantity)
    {
        parent::__construct($equipment);
    }

    public function action(): string
    {
        return 'equipment.quantity_changed';
    }

    public function changes(): array
    {
        return ['quantity' => $this->quantity];
    }
}
