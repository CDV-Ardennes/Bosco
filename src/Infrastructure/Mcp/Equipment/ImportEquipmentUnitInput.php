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

    /** what the unit has of its own, such as its size, its colour or its condition */
    public ?string $notes = null;

    /** the value of the unit when it entered the inventory, in euro cents; the price of the row by default */
    public ?int $priceAtArrival = null;

    /** out_of_service only: why the unit can't be used */
    public ?string $statusComment = null;
}
