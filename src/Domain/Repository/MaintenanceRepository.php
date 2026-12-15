<?php
declare(strict_types=1);

namespace App\Domain\Repository;

use App\Domain\Exception\MaintenanceException;
use App\Domain\Model\Maintenance;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\EquipmentId;
use App\Domain\ValueObject\Id\MaintenanceId;
use Pagerfanta\PagerfantaInterface;

interface MaintenanceRepository
{
    /**
     * @throws MaintenanceException when the maintenance does not exist or belongs to another association
     */
    public function get(AssociationId $associationId, MaintenanceId $id): Maintenance;

    /**
     * The maintenances of one equipment and of its units, with their operations.
     *
     * @return list<Maintenance> the latest first
     */
    public function listByEquipment(AssociationId $associationId, EquipmentId $equipmentId): array;

    /**
     * The latest maintenances of each equipment of the association, with their operations. The maintenances of an
     * equipment and of its units share the limit. The maintenances of a decommissioned equipment or unit are left out
     * before the limit is applied.
     *
     * @param positive-int $perEquipment
     *
     * @return list<Maintenance> the latest first
     */
    public function listLatestByEquipment(AssociationId $associationId, int $perEquipment): array;

    /**
     * The maintenances of the association, or of one equipment and its units, with their operations, one page at a
     * time.
     *
     * @param int $page from 1
     *
     * @return PagerfantaInterface<Maintenance> the latest first
     */
    public function paginate(AssociationId $associationId, ?EquipmentId $equipmentId, int $page, int $maxPerPage): PagerfantaInterface;

    public function save(Maintenance $maintenance): void;

    public function remove(Maintenance $maintenance): void;
}
