<?php
declare(strict_types=1);

namespace App\Application\Inventory;

use App\Domain\Repository\EquipmentRepository;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\EquipmentId;
use App\Domain\ValueObject\Id\EquipmentUnitId;

/**
 * Changes the price at arrival and the notes of a unit of a pooled equipment.
 */
final readonly class UpdateEquipmentUnit
{
    public function __construct(private EquipmentRepository $equipmentRepository)
    {
    }

    /**
     * @param int|null $priceAtArrival in euro cents, null to take the price of the equipment
     */
    public function __invoke(AssociationId $associationId, EquipmentId $id, EquipmentUnitId $unitId, ?int $priceAtArrival, ?string $notes): void
    {
        $equipment = $this->equipmentRepository->get($associationId, $id);
        $equipment->describeUnit($unitId, $priceAtArrival, $notes);
        $this->equipmentRepository->save($equipment);
    }
}
