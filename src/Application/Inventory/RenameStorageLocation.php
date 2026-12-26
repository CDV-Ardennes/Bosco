<?php
declare(strict_types=1);

namespace App\Application\Inventory;

use App\Domain\Repository\StorageLocationRepository;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\StorageLocationId;

final readonly class RenameStorageLocation
{
    public function __construct(private StorageLocationRepository $storageLocationRepository)
    {
    }

    public function __invoke(AssociationId $associationId, StorageLocationId $id, string $name): void
    {
        $location = $this->storageLocationRepository->get($associationId, $id);
        $location->rename($name);
        $this->storageLocationRepository->save($location);
    }
}
