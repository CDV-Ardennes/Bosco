<?php
declare(strict_types=1);

namespace App\Application\Inventory;

use App\Domain\Model\Equipment;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\EquipmentId;
use Finite\StateMachine;

final readonly class ApplyEquipmentTransition
{
    public function __construct(
        private EquipmentRepository $equipmentRepository,
        private StateMachine $stateMachine,
    ) {
    }

    public function __invoke(AssociationId $associationId, EquipmentId $id, string $transition, ?string $statusComment = null): Equipment
    {
        $equipment = $this->equipmentRepository->get($associationId, $id);
        $equipment->applyTransition($this->stateMachine, $transition, $statusComment);
        $this->equipmentRepository->save($equipment);

        return $equipment;
    }
}
