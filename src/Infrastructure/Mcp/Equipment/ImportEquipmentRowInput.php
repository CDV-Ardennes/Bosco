<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Equipment;

use ApiPlatform\Metadata\ApiProperty;

/**
 * One row of import_equipment. The fields that a processing mode doesn't use are ignored.
 */
final class ImportEquipmentRowInput
{
    /** the id of the category, see list_categories: its processing mode decides the fields to send */
    #[ApiProperty(required: true)]
    public string $categoryId;

    #[ApiProperty(required: true)]
    public string $name;

    /** Y-m-d, today by default */
    public ?string $inventoryEntryDate = null;

    #[ApiProperty(schema: ['description' => 'the initial state of the equipment, or of the units of a pooled equipment that have no state, in_service by default', 'type' => ['string', 'null'], 'enum' => ImportEquipmentUnitInput::STATES])]
    public ?string $state = null;

    /** out_of_service only: why the equipment, or the units with no comment, can't be used */
    public ?string $statusComment = null;

    /** required for the quantity mode */
    public ?int $quantity = null;

    /** for the individual mode */
    public ?string $serialNumber = null;

    /** @var list<ImportEquipmentUnitInput>|null the units of a pooled equipment */
    public ?array $units = null;

    /** the name of the location, such as "Hangar", see list_locations. It is matched without regard to case, and created when it does not exist */
    public ?string $location = null;

    /** where the equipment is in its location, such as "Rack 01" */
    public ?string $locationDetail = null;

    public ?string $internalReference = null;

    public ?string $notes = null;

    /** the value of one item when it entered the inventory, in euro cents */
    public ?int $priceAtArrival = null;

    /** the percentage of the price at arrival lost each full year, from 0 to 100, with at most two decimals */
    public ?float $yearlyDecrease = null;

    /** what one item would cost today, in euro cents */
    public ?int $estimatedReplacementPrice = null;

    /** four digits, such as "2021" */
    public ?string $manufacturingYear = null;

    /** @var array<string, string|int|float|bool|null>|null */
    #[ApiProperty(schema: ['description' => 'the values of the equipment by attribute name of the category, such as {"Couleur": "Noir"}, see list_categories. A value that does not match the type of its attribute goes to the notes. Pooled mode: a value that every unit has goes to the equipment', 'type' => ['object', 'null'], 'additionalProperties' => ['type' => ['string', 'number', 'boolean', 'null']]])]
    public ?array $attributes = null;
}
