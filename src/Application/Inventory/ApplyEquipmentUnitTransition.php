<?php
declare(strict_types=1);

namespace App\Application\Inventory;

use App\Domain\Repository\EquipmentRepository;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\EquipmentId;
use App\Domain\ValueObject\Id\EquipmentUnitId;
use Finite\StateMachine;

final readonly class ApplyEquipmentUnitTransition
{
    public function __construct(
        private EquipmentRepository $equipmentRepository,
        private StateMachine $stateMachine,
    ) {
    }

    public function __invoke(AssociationId $associationId, EquipmentId $id, EquipmentUnitId $unitId, string $transition, ?string $statusComment = null): void
    {
        $equipment = $this->equipmentRepository->get($associationId, $id);
        $equipment->applyUnitTransition($this->stateMachine, $unitId, $transition, $statusComment);
        $this->equipmentRepository->save($equipment);
    }
}
