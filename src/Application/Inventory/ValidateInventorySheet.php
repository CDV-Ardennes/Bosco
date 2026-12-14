<?php
declare(strict_types=1);

namespace App\Application\Inventory;

use App\Domain\Model\InventorySheet;
use App\Domain\Model\User;
use App\Domain\Repository\InventoryRepository;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\InventoryId;
use App\Domain\ValueObject\Id\InventorySheetId;

/**
 * Validates a draft sheet as it is, and applies its result to the equipment.
 */
final readonly class ValidateInventorySheet
{
    public function __construct(
        private InventoryRepository $inventoryRepository,
        private InventorySheetSaver $saver,
    ) {
    }

    public function __invoke(AssociationId $associationId, InventoryId $inventoryId, InventorySheetId $sheetId, User $actor): InventorySheet
    {
        $inventory = $this->inventoryRepository->get($associationId, $inventoryId);
        $sheet = $inventory->sheet($sheetId);
        $this->saver->save($inventory, $sheet, null, true, $actor);

        return $sheet;
    }
}
