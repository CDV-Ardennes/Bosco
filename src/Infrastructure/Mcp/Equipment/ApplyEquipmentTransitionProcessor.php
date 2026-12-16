<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Equipment;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Application\Inventory\ApplyEquipmentTransition as ApplyEquipmentTransitionUseCase;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\ValueObject\Id\EquipmentId;
use App\Infrastructure\Mcp\CurrentMember;
use App\Infrastructure\Mcp\UnitArgument;

/**
 * @implements ProcessorInterface<ApplyEquipmentTransitionInput, GetEquipment>
 */
final readonly class ApplyEquipmentTransitionProcessor implements ProcessorInterface
{
    public function __construct(
        private GetEquipmentView $view,
        private EquipmentRepository $equipmentRepository,
        private ApplyEquipmentTransitionUseCase $applyTransition,
        private CurrentMember $currentMember,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): GetEquipment
    {
        $associationId = $this->currentMember->association()->id;
        $equipment = $this->equipmentRepository->get($associationId, new EquipmentId($data->equipmentId));
        $unit = UnitArgument::of($equipment, $data->unitId, $data->unitLabel, required: true);

        return $this->view->of(($this->applyTransition)($associationId, $equipment->id, $unit?->id, $data->transition, $data->statusComment));
    }
}
