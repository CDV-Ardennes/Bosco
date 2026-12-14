<?php
declare(strict_types=1);

namespace App\Domain\Repository;

use App\Domain\Exception\EquipmentException;
use App\Domain\Model\Equipment;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\CategoryId;
use App\Domain\ValueObject\Id\EquipmentId;
use Pagerfanta\PagerfantaInterface;

interface EquipmentRepository
{
    /**
     * @throws EquipmentException when the equipment does not exist or belongs to another association
     */
    public function get(AssociationId $associationId, EquipmentId $id): Equipment;

    /**
     * @param CategoryId|null $categoryId only the equipment of this category
     *
     * @return list<Equipment> sorted by name
     */
    public function listByAssociation(AssociationId $associationId, ?CategoryId $categoryId = null): array;

    /**
     * The same list as listByAssociation(), one page at a time.
     *
     * @param CategoryId|null $categoryId only the equipment of this category
     * @param int             $page       from 1
     *
     * @return PagerfantaInterface<Equipment>
     */
    public function paginateByAssociation(AssociationId $associationId, ?CategoryId $categoryId, int $page, int $maxPerPage): PagerfantaInterface;

    /**
     * The same list as listByAssociation(), filtered, one page at a time.
     *
     * @param int $page from 1
     *
     * @return PagerfantaInterface<Equipment>
     */
    public function search(AssociationId $associationId, EquipmentSearch $search, int $page, int $maxPerPage): PagerfantaInterface;

    /**
     * The equipment of the association with their category and their units, for the valuation screen (ADR 0012).
     *
     * @return list<Equipment> sorted by category name, then by name
     */
    public function listForValuation(AssociationId $associationId): array;

    public function existsInCategory(AssociationId $associationId, CategoryId $categoryId): bool;

    public function save(Equipment $equipment): void;

    public function remove(Equipment $equipment): void;
}
