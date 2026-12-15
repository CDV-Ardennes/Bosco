<?php
declare(strict_types=1);

namespace App\Domain\Repository;

use App\Domain\Exception\MaintenanceException;
use App\Domain\Model\MaintenanceOperation;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\EquipmentId;
use App\Domain\ValueObject\Id\EquipmentUnitId;
use App\Domain\ValueObject\Id\MaintenanceOperationId;

interface MaintenanceOperationRepository
{
    /**
     * @throws MaintenanceException when the operation does not exist or belongs to another association
     */
    public function get(AssociationId $associationId, MaintenanceOperationId $id): MaintenanceOperation;

    /**
     * The planned operations of the association, or of one equipment and its units, decommissioned items included.
     *
     * @return list<MaintenanceOperation> sorted by date
     */
    public function listPlanned(AssociationId $associationId, ?EquipmentId $equipmentId = null): array;

    /**
     * The planned operations of one item: the equipment itself when $unitId is null, or one of its units.
     *
     * @return list<MaintenanceOperation> sorted by date
     */
    public function listPlannedForItem(AssociationId $associationId, EquipmentId $equipmentId, ?EquipmentUnitId $unitId): array;

    /**
     * The planned operations with the nearest dates, the overdue ones first. Decommissioned equipment and units are
     * left out.
     *
     * @return list<MaintenanceOperation> sorted by date
     */
    public function listNextPlanned(AssociationId $associationId, int $limit): array;

    /**
     * The done operations with the latest dates, with their maintenance. Decommissioned equipment and units are left
     * out.
     *
     * @return list<MaintenanceOperation> the latest first
     */
    public function listLatestDone(AssociationId $associationId, int $limit): array;

    /**
     * The names of the operations already used in the association, planned or done.
     *
     * @return list<string> sorted
     */
    public function listNames(AssociationId $associationId): array;

    public function save(MaintenanceOperation $operation): void;

    public function remove(MaintenanceOperation $operation): void;
}
