<?php
declare(strict_types=1);

namespace App\Application\Inventory;

use App\Application\Photo\PhotoUpload;
use App\Domain\Model\Equipment;
use App\Domain\Model\Inventory;
use App\Domain\Model\InventorySheet;
use App\Domain\Model\ProcessingMode;
use App\Domain\Model\User;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\Repository\InventoryRepository;
use App\Domain\Service\PhotoStorage;
use App\Domain\Service\TransactionRunner;
use Finite\StateMachine;

/**
 * The end of RecordInventorySheet and UpdateInventorySheet: stores the photo, validates the sheet and applies its
 * result to the equipment when asked, then saves the inventory and the equipment in one transaction (ADR 0014).
 *
 * @internal
 */
final readonly class InventorySheetSaver
{
    public function __construct(
        private EquipmentRepository $equipmentRepository,
        private InventoryRepository $inventoryRepository,
        private PhotoStorage $photoStorage,
        private TransactionRunner $transactionRunner,
        private StateMachine $stateMachine,
    ) {
    }

    public function save(Inventory $inventory, InventorySheet $sheet, ?PhotoUpload $photo, bool $validate, User $actor): void
    {
        $stored = $replaced = null;
        if (null !== $photo) {
            $stored = $sheet->photoPathFor($photo->extension);
            $this->photoStorage->store($stored, $photo->contents);
        }

        try {
            if (null !== $stored) {
                $replaced = $inventory->attachPhoto($sheet->id, $stored);
            }
            if ($validate) {
                // The equipment first: a refused transition throws before the sheet changes.
                $this->apply($inventory->equipment, $sheet);
                $inventory->validateSheet($sheet->id, $actor);
            }

            $this->transactionRunner->run(function () use ($inventory): void {
                $this->equipmentRepository->save($inventory->equipment);
                $this->inventoryRepository->save($inventory);
            });
        } catch (\Throwable $e) {
            if (null !== $stored) {
                $this->photoStorage->delete($stored);
            }

            throw $e;
        }

        if (null !== $replaced && $replaced !== $stored) {
            $this->photoStorage->delete($replaced);
        }
    }

    private function apply(Equipment $equipment, InventorySheet $sheet): void
    {
        if (ProcessingMode::Quantity === $equipment->category->processingMode) {
            \assert(null !== $sheet->quantity);
            if ($sheet->quantity !== $equipment->quantity) {
                $equipment->changeQuantity($sheet->quantity);
            }

            return;
        }

        \assert(null !== $sheet->state);
        if (null !== $sheet->unit) {
            $equipment->changeUnitStateTo($this->stateMachine, $sheet->unit->id, $sheet->state, $sheet->comment);
        } else {
            $equipment->changeStateTo($this->stateMachine, $sheet->state, $sheet->comment);
        }
    }
}
