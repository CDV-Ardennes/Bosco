<?php
declare(strict_types=1);

namespace App\Application\Inventory;

use App\Domain\Model\InventorySheet;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\Service\PhotoStorage;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\EquipmentId;
use App\Domain\ValueObject\Id\EquipmentUnitId;

/**
 * Removes a unit. The database deletes its inventory sheets, and this use case deletes their photos.
 */
final readonly class RemoveEquipmentUnit
{
    public function __construct(
        private EquipmentRepository $equipmentRepository,
        private PhotoStorage $photoStorage,
    ) {
    }

    public function __invoke(AssociationId $associationId, EquipmentId $id, EquipmentUnitId $unitId): void
    {
        $equipment = $this->equipmentRepository->get($associationId, $id);
        $photoDirectory = InventorySheet::unitPhotoDirectory($equipment->unit($unitId));
        $equipment->removeUnit($unitId);
        $this->equipmentRepository->save($equipment);
        $this->photoStorage->deleteDirectory($photoDirectory);
    }
}
