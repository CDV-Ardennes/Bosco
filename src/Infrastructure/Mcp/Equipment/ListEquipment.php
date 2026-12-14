<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Equipment;

use ApiPlatform\Metadata\McpTool;
use App\Infrastructure\Security\AssociationVoter;

#[McpTool(
    name: 'list_equipment',
    description: 'Lists the equipment of the association, sorted by name, 25 per page, with optional filters. Each item gives its state, its quantity (quantity mode) or the number of its units in each state (pooled mode). Use get_equipment for the units.',
    annotations: ['readOnlyHint' => true],
    security: 'is_granted("'.AssociationVoter::MEMBER.'", user.association)',
    input: ListEquipmentInput::class,
    processor: ListEquipmentProcessor::class,
)]
final readonly class ListEquipment
{
    /**
     * @param list<EquipmentSummary> $equipment
     */
    public function __construct(
        public array $equipment,
        public int $page,
        public int $pageCount,
        public int $total,
    ) {
    }
}
