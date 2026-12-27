<?php
declare(strict_types=1);

namespace App\Application\Inventory;

use App\Domain\Exception\StorageLocationInUse;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\Repository\StorageLocationRepository;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\StorageLocationId;

final readonly class DeleteStorageLocation
{
    public function __construct(
        private StorageLocationRepository $storageLocationRepository,
        private EquipmentRepository $equipmentRepository,
    ) {
    }

    /**
     * @throws StorageLocationInUse when equipment or units reference the location
     */
    public function __invoke(AssociationId $associationId, StorageLocationId $id): void
    {
        $location = $this->storageLocationRepository->get($associationId, $id);
        $count = $this->equipmentRepository->countItemsInStorageLocation($associationId, $location->id);
        if ($count > 0) {
            throw new StorageLocationInUse($count);
        }

        $this->storageLocationRepository->remove($location);
    }
}
