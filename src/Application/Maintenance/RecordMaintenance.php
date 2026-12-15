<?php
declare(strict_types=1);

namespace App\Application\Maintenance;

use App\Domain\Exception\EquipmentException;
use App\Domain\Exception\MaintenanceException;
use App\Domain\Model\Maintenance;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\Repository\MaintenanceOperationRepository;
use App\Domain\Repository\MaintenanceRepository;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\EquipmentId;
use App\Domain\ValueObject\Id\EquipmentUnitId;
use App\Domain\ValueObject\Id\MaintenanceOperationId;
use App\Domain\ValueObject\PerformedOperation;
use App\Domain\ValueObject\Performer;

/**
 * Records a maintenance of an equipment, or of a unit of a pooled equipment (ADR 0026). The planned operations that
 * were done join the maintenance, and the extra operations are created in it. One flush saves them all.
 */
final readonly class RecordMaintenance
{
    public function __construct(
        private EquipmentRepository $equipmentRepository,
        private MaintenanceOperationRepository $maintenanceOperationRepository,
        private MaintenanceRepository $maintenanceRepository,
    ) {
    }

    /**
     * @param array<string, array{remark: ?string, cost: ?int}> $plannedOperations by id of the planned operation, the cost in euro cents
     * @param list<PerformedOperation>                          $extraOperations
     *
     * @throws EquipmentException   when the equipment or the unit does not exist
     * @throws MaintenanceException when a planned operation does not exist, or a rule of the maintenance is broken
     */
    public function __invoke(
        AssociationId $associationId,
        EquipmentId $equipmentId,
        ?EquipmentUnitId $unitId,
        \DateTimeImmutable $date,
        Performer $performer,
        ?string $comment,
        array $plannedOperations,
        array $extraOperations,
    ): Maintenance {
        $equipment = $this->equipmentRepository->get($associationId, $equipmentId);
        $unit = null === $unitId ? null : $equipment->unit($unitId);

        $planned = [];
        foreach ($plannedOperations as $id => ['remark' => $remark, 'cost' => $cost]) {
            $planned[] = [
                'operation' => $this->maintenanceOperationRepository->get($associationId, new MaintenanceOperationId((string) $id)),
                'remark' => $remark,
                'cost' => $cost,
            ];
        }

        $maintenance = Maintenance::record($equipment, $unit, $date, $performer, $comment, $planned, $extraOperations);
        $this->maintenanceRepository->save($maintenance);

        return $maintenance;
    }
}
