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
        private EquipmentRepository $equipment,
        private StateMachine $stateMachine,
    ) {
    }

    public function __invoke(AssociationId $associationId, EquipmentId $id, EquipmentUnitId $unitId, string $transition): void
    {
        $equipment = $this->equipment->get($associationId, $id);
        $equipment->applyUnitTransition($this->stateMachine, $unitId, $transition);
        $this->equipment->save($equipment);
    }
}
