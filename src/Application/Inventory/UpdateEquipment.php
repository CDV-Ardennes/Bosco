<?php
declare(strict_types=1);

namespace App\Application\Inventory;

use App\Domain\Exception\EquipmentException;
use App\Domain\Model\Equipment;
use App\Domain\Model\ProcessingMode;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\ValueObject\EquipmentDetails;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\EquipmentId;

final readonly class UpdateEquipment
{
    public function __construct(private EquipmentRepository $equipmentRepository)
    {
    }

    /**
     * @param int|null             $quantity        required for the Quantity mode, ignored otherwise
     * @param string|null          $serialNumber    used by the Individual mode only
     * @param array<string, mixed> $attributeValues the values of the attributes of the category, by attribute id; null
     *                                              or an empty text removes a value, a missing id keeps it
     */
    public function __invoke(
        AssociationId $associationId,
        EquipmentId $id,
        EquipmentDetails $details,
        ?int $quantity = null,
        ?string $serialNumber = null,
        array $attributeValues = [],
    ): Equipment {
        $equipment = $this->equipmentRepository->get($associationId, $id);
        $equipment->describe($details);

        match ($equipment->category->processingMode) {
            ProcessingMode::Quantity => $equipment->changeQuantity($quantity ?? throw EquipmentException::invalidQuantity()),
            ProcessingMode::Individual => $equipment->changeSerialNumber($serialNumber),
            ProcessingMode::Pooled => null,
        };
        $equipment->changeAttributeValues($attributeValues);
        $this->equipmentRepository->save($equipment);

        return $equipment;
    }
}
