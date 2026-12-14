<?php
declare(strict_types=1);

namespace App\Application\Inventory;

use App\Domain\Repository\EquipmentRepository;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\EquipmentId;
use App\Domain\ValueObject\Id\EquipmentUnitId;

final readonly class ChangeEquipmentUnitPrice
{
    public function __construct(private EquipmentRepository $equipmentRepository)
    {
    }

    /**
     * @param int|null $priceAtArrival in euro cents, null to take the price of the equipment
     */
    public function __invoke(AssociationId $associationId, EquipmentId $id, EquipmentUnitId $unitId, ?int $priceAtArrival): void
    {
        $equipment = $this->equipmentRepository->get($associationId, $id);
        $equipment->changeUnitPriceAtArrival($unitId, $priceAtArrival);
        $this->equipmentRepository->save($equipment);
    }
}
