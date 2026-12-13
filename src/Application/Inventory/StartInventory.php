<?php
declare(strict_types=1);

namespace App\Application\Inventory;

use App\Domain\Model\Inventory;
use App\Domain\Model\User;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\Repository\InventoryRepository;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\EquipmentId;

/**
 * Starts an inventory session, or resumes the session in progress of the equipment.
 */
final readonly class StartInventory
{
    public function __construct(
        private EquipmentRepository $equipmentRepository,
        private InventoryRepository $inventoryRepository,
    ) {
    }

    public function __invoke(AssociationId $associationId, EquipmentId $equipmentId, ?User $startedBy): Inventory
    {
        $equipment = $this->equipmentRepository->get($associationId, $equipmentId);

        $inventory = $this->inventoryRepository->findInProgress($associationId, $equipment->id);
        if (null === $inventory) {
            $inventory = Inventory::start($equipment, $startedBy);
            $this->inventoryRepository->save($inventory);
        }

        return $inventory;
    }
}
