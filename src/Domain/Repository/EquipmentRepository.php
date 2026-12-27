<?php
declare(strict_types=1);

namespace App\Domain\Repository;

use App\Domain\Exception\EquipmentException;
use App\Domain\Model\Equipment;
use App\Domain\Model\EquipmentUnit;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\CategoryId;
use App\Domain\ValueObject\Id\EquipmentId;
use App\Domain\ValueObject\Id\StorageLocationId;
use App\Domain\ValueObject\ShortCode;
use Pagerfanta\PagerfantaInterface;

interface EquipmentRepository
{
    /**
     * @throws EquipmentException when the equipment does not exist or belongs to another association
     */
    public function get(AssociationId $associationId, EquipmentId $id): Equipment;

    /**
     * The equipment that has the short code, in any association: the short URL has no slug (ADR 0029).
     *
     * @throws EquipmentException when no equipment has the code
     */
    public function getByShortCode(ShortCode $shortCode): Equipment;

    /**
     * The unit that has the short code, in any association: the short URL has no slug (ADR 0029).
     *
     * @throws EquipmentException when no unit has the code
     */
    public function getUnitByShortCode(ShortCode $shortCode): EquipmentUnit;

    /**
     * @param CategoryId|null $categoryId only the equipment of this category
     *
     * @return list<Equipment> sorted by name
     */
    public function listByAssociation(AssociationId $associationId, ?CategoryId $categoryId = null): array;

    /**
     * The same list as listByAssociation(), filtered, one page at a time.
     *
     * @param int $page from 1
     *
     * @return PagerfantaInterface<Equipment>
     */
    public function search(AssociationId $associationId, EquipmentSearch $search, int $page, int $maxPerPage): PagerfantaInterface;

    /**
     * The equipment of the association with their category, their units and the locations, for the valuation screen
     * (ADR 0012) and the inventory book (ADR 0032).
     *
     * @return list<Equipment> sorted by category name, then by name
     */
    public function listForValuation(AssociationId $associationId): array;

    public function existsInCategory(AssociationId $associationId, CategoryId $categoryId): bool;

    /**
     * The number of equipment and units that reference the location. The units without a location of their own don't
     * count.
     */
    public function countItemsInStorageLocation(AssociationId $associationId, StorageLocationId $storageLocationId): int;

    /**
     * Saves the equipment. A new unit whose short code another unit already has gets a new code first (ADR 0029).
     */
    public function save(Equipment $equipment): void;

    public function remove(Equipment $equipment): void;
}
