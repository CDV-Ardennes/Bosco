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
     * The sessions in progress of the association, the oldest first, with their equipment, units and sheets.
     *
     * @return list<Inventory>
     */
    public function listInProgressByAssociation(AssociationId $associationId): array;

    /**
     * @return list<Inventory> the most recent first
     */
    public function listByEquipment(AssociationId $associationId, EquipmentId $equipmentId): array;

    public function save(Inventory $inventory): void;
}
