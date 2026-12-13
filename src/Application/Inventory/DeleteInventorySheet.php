<?php
declare(strict_types=1);

namespace App\Application\Inventory;

use App\Domain\Repository\InventoryRepository;
use App\Domain\Service\PhotoStorage;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\InventoryId;
use App\Domain\ValueObject\Id\InventorySheetId;

/**
 * Deletes a draft sheet and its photo.
 */
final readonly class DeleteInventorySheet
{
    public function __construct(
        private InventoryRepository $inventoryRepository,
        private PhotoStorage $photoStorage,
    ) {
    }

    public function __invoke(AssociationId $associationId, InventoryId $inventoryId, InventorySheetId $sheetId): void
    {
        $inventory = $this->inventoryRepository->get($associationId, $inventoryId);
        $sheet = $inventory->removeDraft($sheetId);
        $this->inventoryRepository->save($inventory);

        if (null !== $sheet->photoPath) {
            $this->photoStorage->delete($sheet->photoPath);
        }
    }
}
