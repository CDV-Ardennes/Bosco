<?php
declare(strict_types=1);

namespace App\Application\Inventory;

use App\Application\Photo\PhotoUpload;
use App\Domain\Model\EquipmentState;
use App\Domain\Model\InventorySheet;
use App\Domain\Model\User;
use App\Domain\Repository\InventoryRepository;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\InventoryId;
use App\Domain\ValueObject\Id\InventorySheetId;

/**
 * Changes a draft sheet, and validates it when asked. A new photo replaces the previous one.
 */
final readonly class UpdateInventorySheet
{
    public function __construct(
        private InventoryRepository $inventoryRepository,
        private InventorySheetSaver $saver,
    ) {
    }

    public function __invoke(
        AssociationId $associationId,
        InventoryId $inventoryId,
        InventorySheetId $sheetId,
        ?int $quantity,
        ?EquipmentState $state,
        ?string $comment,
        ?PhotoUpload $photo,
        bool $validate,
        User $actor,
    ): InventorySheet {
        $inventory = $this->inventoryRepository->get($associationId, $inventoryId);
        $sheet = $inventory->updateDraft($sheetId, $quantity, $state, $comment, $actor);
        $this->saver->save($inventory, $sheet, $photo, $validate, $actor);

        return $sheet;
    }
}
