<?php
declare(strict_types=1);

namespace App\Application\Inventory;

use App\Domain\Repository\EquipmentRepository;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\EquipmentId;
use App\Domain\ValueObject\Id\EquipmentUnitId;

final readonly class RemoveEquipmentUnit
{
    public function __construct(private EquipmentRepository $equipment)
    {
    }

    public function __invoke(AssociationId $associationId, EquipmentId $id, EquipmentUnitId $unitId): void
    {
        $equipment = $this->equipment->get($associationId, $id);
        $equipment->removeUnit($unitId);
        $this->equipment->save($equipment);
    }
}
