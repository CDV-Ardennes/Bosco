<?php
declare(strict_types=1);

namespace App\Application\Inventory;

use App\Domain\Model\StorageLocation;
use App\Domain\Repository\AssociationRepository;
use App\Domain\Repository\StorageLocationRepository;
use App\Domain\ValueObject\Id\AssociationId;

final readonly class CreateStorageLocation
{
    public function __construct(
        private AssociationRepository $associationRepository,
        private StorageLocationRepository $storageLocationRepository,
    ) {
    }

    public function __invoke(AssociationId $associationId, string $name): StorageLocation
    {
        $location = new StorageLocation($this->associationRepository->get($associationId), $name);
        $this->storageLocationRepository->save($location);

        return $location;
    }
}
