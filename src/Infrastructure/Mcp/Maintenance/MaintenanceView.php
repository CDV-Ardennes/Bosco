<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Maintenance;

use App\Domain\Model\Maintenance;

final readonly class MaintenanceView
{
    /**
     * @param list<DoneOperationView> $operations
     */
    public function __construct(
        public string $id,
        /** Y-m-d */
        public string $date,
        public string $equipmentId,
        public string $equipmentName,
        /** null when the maintenance targets the equipment itself */
        public ?string $unitId,
        public ?string $unitLabel,
        /** the name of the member or the typed name; null when the member is deleted */
        public ?string $performer,
        /** set when the performer is a member of the association */
        public ?string $performerMemberId,
        public ?string $comment,
        public array $operations,
        /** in euro cents, the sum of the costs of the operations */
        public int $totalCost,
    ) {
    }

    public static function fromMaintenance(Maintenance $maintenance): self
    {
        $member = $maintenance->performer;

        return new self(
            (string) $maintenance->id,
            $maintenance->date->format('Y-m-d'),
            (string) $maintenance->equipment->id,
            $maintenance->equipment->name,
            null === $maintenance->unit ? null : (string) $maintenance->unit->id,
            $maintenance->unit?->label,
            null === $member ? $maintenance->performerName : $member->firstName.' '.$member->lastName,
            null === $member ? null : (string) $member->id,
            $maintenance->comment,
            array_map(DoneOperationView::fromOperation(...), $maintenance->operations()),
            $maintenance->totalCost(),
        );
    }
}
