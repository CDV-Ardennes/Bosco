<?php
declare(strict_types=1);

namespace App\Application\Maintenance;

use App\Domain\Exception\EquipmentException;
use App\Domain\Exception\MaintenanceException;
use App\Domain\Model\MaintenanceOperation;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\Repository\MaintenanceOperationRepository;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\EquipmentId;
use App\Domain\ValueObject\Id\EquipmentUnitId;

/**
 * Plans an operation on an equipment, or on a unit of a pooled equipment (ADR 0026).
 */
final readonly class PlanMaintenanceOperation
{
    public function __construct(
        private EquipmentRepository $equipmentRepository,
        private MaintenanceOperationRepository $maintenanceOperationRepository,
    ) {
    }

    /**
     * @throws EquipmentException   when the equipment or the unit does not exist
     * @throws MaintenanceException when the unit is not allowed, or the name is invalid
     */
    public function __invoke(
        AssociationId $associationId,
        EquipmentId $equipmentId,
        ?EquipmentUnitId $unitId,
        string $name,
        \DateTimeImmutable $date,
        ?string $note,
    ): MaintenanceOperation {
        $equipment = $this->equipmentRepository->get($associationId, $equipmentId);
        $unit = null === $unitId ? null : $equipment->unit($unitId);

        $operation = MaintenanceOperation::plan($equipment, $unit, $name, $date, $note);
        $this->maintenanceOperationRepository->save($operation);

        return $operation;
    }
}
