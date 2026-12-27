<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Equipment;

use ApiPlatform\Metadata\McpTool;
use App\Domain\Model\Equipment;
use App\Infrastructure\Security\AssociationVoter;

#[McpTool(
    name: 'get_equipment',
    description: 'Returns the details of one piece of equipment: its category and processing mode, its state or quantity, its status comment, its location, its prices, its attribute values (the custom attributes of its category, such as the references of the filters of an engine), its units with their labels, states, status comments, locations, prices and the attribute values that replace the ones of the equipment (pooled mode), the id of its inventory session in progress, and whether it has a usage guide, see read_usage_guide.',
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
        /** the value of one item when it entered the inventory, in euro cents */
        public ?int $priceAtArrival,
        /** the percentage of the price at arrival lost each full year */
        public ?float $yearlyDecrease,
        /** what one item would cost today, in euro cents */
        public ?int $estimatedReplacementPrice,
        public ?string $notes,
        /** @var list<AttributeValueView> the values of the custom attributes of the category, in order */
        public array $attributes,
        public array $units,
        /** the inventory session in progress, see start_or_resume_inventory */
        public ?string $inventoryInProgressId,
        /** whether read_usage_guide can read a usage guide */
        public bool $hasUsageGuide,
    ) {
    }

    public static function fromEquipment(Equipment $equipment, ?string $inventoryInProgressId): self
    {
        return new self(
            EquipmentSummary::fromEquipment($equipment),
            $equipment->inventoryEntryDate->format('Y-m-d'),
            $equipment->manufacturingYear?->value,
            $equipment->priceAtArrival,
            null === $equipment->yearlyDecrease ? null : $equipment->yearlyDecrease->hundredths / 100,
            $equipment->estimatedReplacementPrice,
            $equipment->notes,
            AttributeValueView::list($equipment->category->attributes, $equipment->attributeValues),
            array_map(UnitView::fromUnit(...), $equipment->units()),
            $inventoryInProgressId,
            null !== $equipment->usageGuidePath,
        );
    }
}
