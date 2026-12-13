<?php
declare(strict_types=1);

namespace App\Domain\Event;

use App\Domain\Model\Equipment;

final readonly class EquipmentSerialNumberChanged extends EquipmentEvent
{
    public function __construct(Equipment $equipment, public ?string $serialNumber)
    {
        parent::__construct($equipment);
    }

    public function action(): string
    {
        return 'equipment.serial_number_changed';
    }

    public function changes(): array
    {
        return ['serial_number' => $this->serialNumber];
    }
}
