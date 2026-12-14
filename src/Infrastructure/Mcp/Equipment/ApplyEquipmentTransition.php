<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Equipment;

use ApiPlatform\Metadata\McpTool;
use App\Domain\Model\Equipment;
use App\Infrastructure\Security\AssociationVoter;

#[McpTool(
    name: 'apply_equipment_transition',
    description: 'Changes the state of a piece of equipment, or of one unit of a pooled equipment (association admins only): send_to_maintenance (from in_service or out_of_service), return_to_service (from out_of_service or in_maintenance), or put_out_of_service (from in_service or in_maintenance). A pooled equipment needs the unitId or the unitLabel of the unit. send_to_maintenance and put_out_of_service take an optional statusComment, the reason; every state change replaces or clears the status comment. Returns the equipment and its units with their new states.',
    annotations: ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false],
    security: 'is_granted("'.AssociationVoter::ADMIN.'", user.association)',
    input: ApplyEquipmentTransitionInput::class,
    processor: ApplyEquipmentTransitionProcessor::class,
)]
final readonly class ApplyEquipmentTransition
{
    /**
     * @param list<UnitView> $units sorted by label, for the pooled mode
     */
    public function __construct(
        public EquipmentSummary $equipment,
        public array $units,
    ) {
    }

    public static function fromEquipment(Equipment $equipment): self
    {
        return new self(EquipmentSummary::fromEquipment($equipment), array_map(UnitView::fromUnit(...), $equipment->units()));
    }
}
