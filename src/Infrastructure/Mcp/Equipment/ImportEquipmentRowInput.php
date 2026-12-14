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

    #[ApiProperty(schema: ['description' => 'the initial state of the equipment, or of the units of a pooled equipment, in_service by default', 'type' => ['string', 'null'], 'enum' => ['planned', 'in_service', null]])]
    public ?string $state = null;

    /** required for the quantity mode */
    public ?int $quantity = null;

    /** for the individual mode */
    public ?string $serialNumber = null;

    /** @var list<string>|null the labels of the units of a pooled equipment, such as "M1", "M2" */
    public ?array $unitLabels = null;

    public ?string $location = null;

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
}
