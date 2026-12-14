<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Equipment;

use ApiPlatform\Metadata\McpTool;
use App\Domain\Model\Equipment;
use App\Infrastructure\Security\AssociationVoter;

#[McpTool(
    name: 'get_equipment',
    description: 'Returns the details of one piece of equipment: its category and processing mode, its state or quantity, its units with their labels and states (pooled mode), and the id of its inventory session in progress.',
    annotations: ['readOnlyHint' => true],
    security: 'is_granted("'.AssociationVoter::MEMBER.'", user.association)',
    input: GetEquipmentInput::class,
    processor: GetEquipmentProcessor::class,
)]
final readonly class GetEquipment
{
    /**
     * @param list<UnitView> $units sorted by label, for the pooled mode
     */
    public function __construct(
        public EquipmentSummary $equipment,
        /** Y-m-d */
        public string $inventoryEntryDate,
        public ?string $manufacturingYear,
        /** in euro cents */
        public ?int $purchaseValue,
        public ?string $notes,
        public array $units,
        /** the inventory session in progress, see start_or_resume_inventory */
        public ?string $inventoryInProgressId,
    ) {
    }

    public static function fromEquipment(Equipment $equipment, ?string $inventoryInProgressId): self
    {
        return new self(
            EquipmentSummary::fromEquipment($equipment),
            $equipment->inventoryEntryDate->format('Y-m-d'),
            $equipment->manufacturingYear?->value,
            $equipment->purchaseValue,
            $equipment->notes,
            array_map(UnitView::fromUnit(...), $equipment->units()),
            $inventoryInProgressId,
        );
    }
}
