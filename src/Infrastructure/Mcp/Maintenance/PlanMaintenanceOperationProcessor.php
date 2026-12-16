<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Maintenance;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Application\Maintenance\PlanMaintenanceOperation as PlanMaintenanceOperationUseCase;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\ValueObject\Id\EquipmentId;
use App\Infrastructure\Mcp\CurrentMember;
use App\Infrastructure\Mcp\UnitArgument;
use Symfony\Component\Clock\ClockInterface;

/**
 * @implements ProcessorInterface<PlanMaintenanceOperationInput, PlanMaintenanceOperation>
 */
final readonly class PlanMaintenanceOperationProcessor implements ProcessorInterface
{
    public function __construct(
        private EquipmentRepository $equipmentRepository,
        private PlanMaintenanceOperationUseCase $planOperation,
        private CurrentMember $currentMember,
        private ClockInterface $clock,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): PlanMaintenanceOperation
    {
        $associationId = $this->currentMember->association()->id;
        $equipment = $this->equipmentRepository->get($associationId, new EquipmentId($data->equipmentId));
        $unit = UnitArgument::of($equipment, $data->unitId, $data->unitLabel);

        $planned = ($this->planOperation)($associationId, $equipment->id, $unit?->id, $data->name, MaintenanceToolInput::date($data->date), $data->note);

        return new PlanMaintenanceOperation(PlannedOperationView::fromOperation($planned, $this->clock->now()));
    }
}
