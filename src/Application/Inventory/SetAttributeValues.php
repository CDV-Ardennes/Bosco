<?php
declare(strict_types=1);

namespace App\Application\Inventory;

use App\Domain\Exception\EquipmentException;
use App\Domain\Exception\ValueObjectException;
use App\Domain\Model\Equipment;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\EquipmentId;
use App\Domain\ValueObject\Id\EquipmentUnitId;

/**
 * Sets the values of some attributes of an equipment, or of one unit of a pooled equipment (ADR 0027). The other
 * attributes keep their values.
 */
final readonly class SetAttributeValues
{
    public function __construct(private EquipmentRepository $equipmentRepository)
    {
    }

    /**
     * @param EquipmentUnitId|null $unitId the unit whose values replace the ones of the equipment, null for the equipment
     * @param array<string, mixed> $values by attribute id; null or an empty text removes a value
     *
     * @throws EquipmentException   when the equipment or the unit is not found, or an id is not an attribute
     * @throws ValueObjectException when a value doesn't match the type of its attribute
     */
    public function __invoke(AssociationId $associationId, EquipmentId $id, ?EquipmentUnitId $unitId, array $values): Equipment
    {
        $equipment = $this->equipmentRepository->get($associationId, $id);
        if (null === $unitId) {
            $equipment->changeAttributeValues($values);
        } else {
            $equipment->changeUnitAttributeValues($unitId, $values);
        }
        $this->equipmentRepository->save($equipment);

        return $equipment;
    }
}
