<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Equipment;

use App\Domain\Model\EquipmentUnit;

final readonly class UnitView
{
    public function __construct(
        public string $id,
        /** the mark on the item, such as "M4" */
        public string $label,
        public string $state,
        /** in euro cents, null when the unit takes the price at arrival of its equipment */
        public ?int $priceAtArrival,
        /** why the unit is out of service or in maintenance */
        public ?string $statusComment,
        /** the name of the location where the unit is: its own, or the one of its equipment */
        public ?string $location,
        /** where the unit is in its location */
        public ?string $locationDetail,
        /** what the unit has of its own, such as its size or its condition */
        public ?string $notes,
        /** @var list<AttributeValueView> the attribute values of the unit, which replace the values of the equipment */
        public array $attributes,
    ) {
    }

    public static function fromUnit(EquipmentUnit $unit): self
    {
        return new self(
            (string) $unit->id,
            $unit->label,
            $unit->state->value,
            $unit->priceAtArrival,
            $unit->statusComment,
            $unit->effectiveStorageLocation()?->name,
            $unit->effectiveLocationDetail(),
            $unit->notes,
            AttributeValueView::list($unit->equipment->category->attributes, $unit->attributeValues),
        );
    }
}
