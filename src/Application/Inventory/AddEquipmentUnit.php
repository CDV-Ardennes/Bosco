<?php
declare(strict_types=1);

namespace App\Application\Inventory;

use App\Domain\Model\EquipmentState;
use App\Domain\Model\EquipmentUnit;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\EquipmentId;

final readonly class AddEquipmentUnit
{
    public function __construct(private EquipmentRepository $equipmentRepository)
    {
    }

    public function __invoke(AssociationId $associationId, EquipmentId $id, string $label, EquipmentState $state): EquipmentUnit
    {
        $equipment = $this->equipmentRepository->get($associationId, $id);
        $unit = $equipment->addUnit($label, $state);
        $this->equipmentRepository->save($equipment);

        return $unit;
    }
}
