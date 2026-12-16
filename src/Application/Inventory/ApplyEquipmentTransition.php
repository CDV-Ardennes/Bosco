<?php
declare(strict_types=1);

namespace App\Application\Inventory;

use App\Domain\Model\Equipment;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\EquipmentId;
use App\Domain\ValueObject\Id\EquipmentUnitId;
use Finite\StateMachine;

final readonly class ApplyEquipmentTransition
{
    public function __construct(
        private EquipmentRepository $equipmentRepository,
        private StateMachine $stateMachine,
    ) {
    }

    /**
     * Applies the transition to a unit of a pooled equipment, or to the equipment when $unitId is null.
     */
    public function __invoke(AssociationId $associationId, EquipmentId $id, ?EquipmentUnitId $unitId, string $transition, ?string $statusComment = null): Equipment
    {
        $equipment = $this->equipmentRepository->get($associationId, $id);
        if (null === $unitId) {
            $equipment->applyTransition($this->stateMachine, $transition, $statusComment);
        } else {
            $equipment->applyUnitTransition($this->stateMachine, $unitId, $transition, $statusComment);
        }
        $this->equipmentRepository->save($equipment);

        return $equipment;
    }
}
