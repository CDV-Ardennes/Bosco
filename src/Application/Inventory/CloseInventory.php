<?php
declare(strict_types=1);

namespace App\Application\Inventory;

use App\Domain\Model\EquipmentState;
use App\Domain\Model\User;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\Repository\InventoryRepository;
use App\Domain\Service\TransactionRunner;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\InventoryId;
use Finite\StateMachine;

/**
 * Closes an inventory session. The units of a pooled equipment that have no sheet become missing (ADR 0014).
 */
final readonly class CloseInventory
{
    public function __construct(
        private EquipmentRepository $equipmentRepository,
        private InventoryRepository $inventoryRepository,
        private TransactionRunner $transactionRunner,
        private StateMachine $stateMachine,
    ) {
    }

    public function __invoke(AssociationId $associationId, InventoryId $inventoryId, ?User $closedBy): void
    {
        $inventory = $this->inventoryRepository->get($associationId, $inventoryId);
        $equipment = $inventory->equipment;
        $remainingUnits = $inventory->remainingUnits();

        $inventory->close($closedBy);
        foreach ($remainingUnits as $unit) {
            $equipment->changeUnitStateTo($this->stateMachine, $unit->id, EquipmentState::Missing);
        }

        $this->transactionRunner->run(function () use ($equipment, $inventory): void {
            $this->equipmentRepository->save($equipment);
            $this->inventoryRepository->save($inventory);
        });
    }
}
