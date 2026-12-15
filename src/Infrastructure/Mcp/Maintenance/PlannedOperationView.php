<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Maintenance;

use App\Domain\Model\MaintenanceOperation;

final readonly class PlannedOperationView
{
    public function __construct(
        public string $id,
        public string $name,
        /** Y-m-d */
        public string $date,
        /** planned on a day before today */
        public bool $overdue,
        public ?string $note,
        public string $equipmentId,
        public string $equipmentName,
        /** null when the operation targets the equipment itself */
        public ?string $unitId,
        public ?string $unitLabel,
    ) {
    }

    public static function fromOperation(MaintenanceOperation $operation, \DateTimeImmutable $today): self
    {
        return new self(
            (string) $operation->id,
            $operation->name,
            $operation->date->format('Y-m-d'),
            $operation->isOverdue($today),
            $operation->remark,
            (string) $operation->equipment->id,
            $operation->equipment->name,
            null === $operation->unit ? null : (string) $operation->unit->id,
            $operation->unit?->label,
        );
    }
}
