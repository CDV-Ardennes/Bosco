<?php
declare(strict_types=1);

namespace App\Application\Inventory;

use App\Domain\Model\StorageLocation;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\EquipmentId;
use App\Domain\ValueObject\Id\EquipmentUnitId;

/**
 * Changes the price at arrival, the notes, the location and the attribute values of a unit of a pooled equipment.
 */
final readonly class UpdateEquipmentUnit
{
    public function __construct(private EquipmentRepository $equipmentRepository)
    {
    }

    /**
     * @param int|null             $priceAtArrival  in euro cents, null to take the price of the equipment
     * @param StorageLocation|null $storageLocation null to take the location of the equipment
     * @param array<string, mixed> $attributeValues the values that replace the ones of the equipment, by attribute id;
     *                                              null or an empty text removes a value, a missing id keeps it
     */
    public function __invoke(
        AssociationId $associationId,
        EquipmentId $id,
        EquipmentUnitId $unitId,
        ?int $priceAtArrival,
        ?string $notes,
        ?StorageLocation $storageLocation,
        ?string $locationDetail,
        array $attributeValues = [],
    ): void {
        $equipment = $this->equipmentRepository->get($associationId, $id);
        $equipment->describeUnit($unitId, $priceAtArrival, $notes);
        $equipment->placeUnit($unitId, $storageLocation, $locationDetail);
        $equipment->changeUnitAttributeValues($unitId, $attributeValues);
        $this->equipmentRepository->save($equipment);
    }
}
