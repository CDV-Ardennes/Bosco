<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Equipment;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Application\Inventory\ApplyEquipmentTransition as ApplyEquipmentTransitionUseCase;
use App\Application\Inventory\ApplyEquipmentUnitTransition as ApplyEquipmentUnitTransitionUseCase;
use App\Domain\Model\ProcessingMode;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\ValueObject\Id\EquipmentId;
use App\Domain\ValueObject\Id\EquipmentUnitId;
use App\Infrastructure\Mcp\CurrentMember;
use App\Infrastructure\Mcp\InvalidToolInput;

/**
 * @implements ProcessorInterface<ApplyEquipmentTransitionInput, ApplyEquipmentTransition>
 */
final readonly class ApplyEquipmentTransitionProcessor implements ProcessorInterface
{
    public function __construct(
        private EquipmentRepository $equipmentRepository,
        private ApplyEquipmentTransitionUseCase $applyTransition,
        private ApplyEquipmentUnitTransitionUseCase $applyUnitTransition,
        private CurrentMember $currentMember,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ApplyEquipmentTransition
    {
        $associationId = $this->currentMember->association()->id;
        $equipment = $this->equipmentRepository->get($associationId, new EquipmentId($data->equipmentId));
        $hasUnit = null !== $data->unitId || null !== $data->unitLabel;

        if (ProcessingMode::Pooled === $equipment->category->processingMode) {
            $unit = match (true) {
                null !== $data->unitId => $equipment->unit(new EquipmentUnitId($data->unitId)),
                null !== $data->unitLabel => $equipment->unitByLabel($data->unitLabel),
                default => throw new InvalidToolInput('A pooled equipment needs the unitId or the unitLabel of the unit.'),
            };
            ($this->applyUnitTransition)($associationId, $equipment->id, $unit->id, $data->transition, $data->statusComment);
        } elseif ($hasUnit) {
            throw new InvalidToolInput('Only a pooled equipment has units. Leave out unitId and unitLabel.');
        } else {
            ($this->applyTransition)($associationId, $equipment->id, $data->transition, $data->statusComment);
        }

        return ApplyEquipmentTransition::fromEquipment($this->equipmentRepository->get($associationId, $equipment->id));
    }
}
