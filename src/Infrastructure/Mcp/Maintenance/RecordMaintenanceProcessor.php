<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Maintenance;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Application\Maintenance\RecordMaintenance as RecordMaintenanceUseCase;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\Repository\MaintenanceOperationRepository;
use App\Domain\ValueObject\Id\EquipmentId;
use App\Domain\ValueObject\Id\MaintenanceOperationId;
use App\Domain\ValueObject\PerformedOperation;
use App\Domain\ValueObject\Performer;
use App\Infrastructure\Mcp\CurrentMember;
use App\Infrastructure\Mcp\UnitArgument;

/**
 * @implements ProcessorInterface<RecordMaintenanceInput, RecordMaintenance>
 */
final readonly class RecordMaintenanceProcessor implements ProcessorInterface
{
    public function __construct(
        private EquipmentRepository $equipmentRepository,
        private MaintenanceOperationRepository $maintenanceOperationRepository,
        private RecordMaintenanceUseCase $recordMaintenance,
        private CurrentMember $currentMember,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): RecordMaintenance
    {
        $member = $this->currentMember->user();
        $associationId = $this->currentMember->association()->id;
        $equipment = $this->equipmentRepository->get($associationId, new EquipmentId($data->equipmentId));
        $unit = UnitArgument::of($equipment, $data->unitId, $data->unitLabel);

        /** @var list<array{id: string, remark?: ?string, cost?: ?int}> $plannedRows see RecordMaintenanceInput::$plannedOperations */
        $plannedRows = $data->plannedOperations;
        $planned = [];
        foreach ($plannedRows as $row) {
            // The note of the planned operation is the default remark (ADR 0026).
            $remark = \array_key_exists('remark', $row)
                ? $row['remark']
                : $this->maintenanceOperationRepository->get($associationId, new MaintenanceOperationId($row['id']))->remark;
            $planned[$row['id']] = ['remark' => $remark, 'cost' => $row['cost'] ?? null];
        }
        /** @var list<array{name: string, remark?: ?string, cost?: ?int}> $extraRows see RecordMaintenanceInput::$extraOperations */
        $extraRows = $data->extraOperations;
        $extra = array_map(static fn (array $row): PerformedOperation => new PerformedOperation($row['name'], $row['remark'] ?? null, $row['cost'] ?? null), $extraRows);

        $performerName = trim($data->performerName ?? '');
        $maintenance = ($this->recordMaintenance)(
            $associationId,
            $equipment->id,
            $unit?->id,
            MaintenanceToolInput::date($data->date),
            '' === $performerName ? Performer::member($member) : Performer::named($performerName),
            $data->comment,
            $planned,
            $extra,
        );

        return new RecordMaintenance(MaintenanceView::fromMaintenance($maintenance));
    }
}
