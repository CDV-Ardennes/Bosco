<?php
declare(strict_types=1);

namespace App\Domain\Repository;

use App\Domain\Exception\InventoryException;
use App\Domain\Model\Inventory;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\EquipmentId;
use App\Domain\ValueObject\Id\InventoryId;

interface InventoryRepository
{
    /**
     * @throws InventoryException when the inventory does not exist or belongs to another association
     */
    public function get(AssociationId $associationId, InventoryId $id): Inventory;

    public function findInProgress(AssociationId $associationId, EquipmentId $equipmentId): ?Inventory;

    /**
     * @return list<Inventory> the most recent first
     */
    public function listByEquipment(AssociationId $associationId, EquipmentId $equipmentId): array;

    public function save(Inventory $inventory): void;
}
