<?php
declare(strict_types=1);

namespace App\Domain\Repository;

use App\Domain\Exception\StorageLocationException;
use App\Domain\Model\StorageLocation;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\StorageLocationId;

interface StorageLocationRepository
{
    /**
     * @throws StorageLocationException when the location does not exist or belongs to another association
     */
    public function get(AssociationId $associationId, StorageLocationId $id): StorageLocation;

    /**
     * @return list<StorageLocation> sorted by name
     */
    public function listByAssociation(AssociationId $associationId): array;

    /**
     * Compares the trimmed names without regard to case.
     *
     * @param StorageLocationId|null $except a location to leave out, such as the location being renamed
     */
    public function nameExists(AssociationId $associationId, string $name, ?StorageLocationId $except = null): bool;

    /**
     * The number of equipment in each location: the results of EquipmentRepository::search() for this location. An
     * equipment counts once per location that it or one of its units references.
     *
     * @return array<string, int> by location id, without the empty locations
     */
    public function countEquipment(AssociationId $associationId): array;

    public function save(StorageLocation $location): void;

    public function remove(StorageLocation $location): void;
}
