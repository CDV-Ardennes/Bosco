<?php
declare(strict_types=1);

namespace App\Domain\Repository;

use App\Domain\Exception\EquipmentException;
use App\Domain\Model\Equipment;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\CategoryId;
use App\Domain\ValueObject\Id\EquipmentId;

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

    public function existsInCategory(AssociationId $associationId, CategoryId $categoryId): bool;

    public function save(Equipment $equipment): void;

    public function remove(Equipment $equipment): void;
}
