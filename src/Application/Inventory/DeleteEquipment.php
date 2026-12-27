<?php
declare(strict_types=1);

namespace App\Application\Inventory;

use App\Domain\Model\InventorySheet;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\Service\DocumentStorage;
use App\Domain\Service\PhotoStorage;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\EquipmentId;

/**
 * Deletes an equipment. The database deletes its inventory sessions, and this use case deletes their
 * photos and the usage guide.
 */
final readonly class DeleteEquipment
{
    public function __construct(
        private EquipmentRepository $equipmentRepository,
        private PhotoStorage $photoStorage,
        private DocumentStorage $documentStorage,
    ) {
    }

    public function __invoke(AssociationId $associationId, EquipmentId $id): void
    {
        $equipment = $this->equipmentRepository->get($associationId, $id);
        $photoDirectory = InventorySheet::equipmentPhotoDirectory($equipment);
        $usageGuideDirectory = $equipment->usageGuideDirectory();
        $this->equipmentRepository->remove($equipment);
        $this->photoStorage->deleteDirectory($photoDirectory);
        $this->documentStorage->deleteDirectory($usageGuideDirectory);
    }
}
