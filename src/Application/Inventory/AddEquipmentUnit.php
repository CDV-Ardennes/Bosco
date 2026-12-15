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

    /**
     * @param int|null    $priceAtArrival in euro cents, null to take the price of the equipment
     * @param string|null $statusComment  for a unit that starts out of service only
     */
    public function __invoke(
        AssociationId $associationId,
        EquipmentId $id,
        string $label,
        EquipmentState $state,
        ?int $priceAtArrival = null,
        ?string $notes = null,
        ?string $statusComment = null,
    ): EquipmentUnit {
        $equipment = $this->equipmentRepository->get($associationId, $id);
        $unit = $equipment->addUnit($label, $state, $priceAtArrival, $notes, $statusComment);
        $this->equipmentRepository->save($equipment);

        return $unit;
    }
}
