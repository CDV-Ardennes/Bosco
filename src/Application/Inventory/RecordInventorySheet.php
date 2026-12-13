<?php
declare(strict_types=1);

namespace App\Application\Inventory;

use App\Application\Photo\PhotoUpload;
use App\Domain\Model\EquipmentState;
use App\Domain\Model\InventorySheet;
use App\Domain\Model\User;
use App\Domain\Repository\InventoryRepository;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\EquipmentUnitId;
use App\Domain\ValueObject\Id\InventoryId;

/**
 * Records the sheet of an item, as a draft or validated. A validated sheet changes the equipment.
 */
final readonly class RecordInventorySheet
{
    public function __construct(
        private InventoryRepository $inventoryRepository,
        private InventorySheetSaver $saver,
    ) {
    }

    public function __invoke(
        AssociationId $associationId,
        InventoryId $inventoryId,
        ?EquipmentUnitId $unitId,
        ?int $quantity,
        ?EquipmentState $state,
        ?string $comment,
        ?PhotoUpload $photo,
        bool $validate,
        User $actor,
    ): InventorySheet {
        $inventory = $this->inventoryRepository->get($associationId, $inventoryId);
        $unit = null === $unitId ? null : $inventory->equipment->unit($unitId);
        $sheet = $inventory->recordSheet($unit, $quantity, $state, $comment, $actor);
        $this->saver->save($inventory, $sheet, $photo, $validate, $actor);

        return $sheet;
    }
}
