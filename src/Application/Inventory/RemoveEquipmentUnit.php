<?php
declare(strict_types=1);

namespace App\Application\Inventory;

use App\Domain\Repository\EquipmentRepository;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\EquipmentId;
use App\Domain\ValueObject\Id\EquipmentUnitId;

final readonly class RemoveEquipmentUnit
{
    public function __construct(private EquipmentRepository $equipmentRepository)
    {
    }

    public function __invoke(AssociationId $associationId, EquipmentId $id, EquipmentUnitId $unitId): void
    {
        $equipment = $this->equipmentRepository->get($associationId, $id);
        $equipment->removeUnit($unitId);
        $this->equipmentRepository->save($equipment);
    }
}
