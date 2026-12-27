<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Equipment;

use ApiPlatform\Metadata\ApiProperty;
use App\Domain\Model\EquipmentState;

/**
 * One unit of a pooled equipment in a row of import_equipment.
 */
final class ImportEquipmentUnitInput
{
    /** The initial states (ADR 0012), and null for the default. */
    public const array STATES = [
        EquipmentState::Planned->value,
        EquipmentState::InService->value,
        EquipmentState::Missing->value,
        EquipmentState::OutOfService->value,
        null,
    ];

    /** the mark on the item, such as "M1" */
    #[ApiProperty(required: true)]
    public string $label;

    #[ApiProperty(schema: ['description' => 'the initial state of the unit, the state of the row by default', 'type' => ['string', 'null'], 'enum' => self::STATES])]
    public ?string $state = null;

    /** what the unit has of its own and that no attribute holds, such as its condition */
    public ?string $notes = null;

    /** the value of the unit when it entered the inventory, in euro cents; the price of the row by default */
    public ?int $priceAtArrival = null;

    /** the name of the location of the unit, when it is not in the location of the row; created when it does not exist */
    public ?string $location = null;

    /** where the unit is in its location, such as "Rack 01" */
    public ?string $locationDetail = null;

    /** out_of_service only: why the unit can't be used */
    public ?string $statusComment = null;

    /** @var array<string, string|int|float|bool|null>|null */
    #[ApiProperty(schema: ['description' => 'the values of the unit by attribute name of the category, such as {"Taille": "M"}. A value that does not match the type of its attribute goes to the notes of the unit', 'type' => ['object', 'null'], 'additionalProperties' => ['type' => ['string', 'number', 'boolean', 'null']]])]
    public ?array $attributes = null;
}
