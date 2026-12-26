<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Equipment;

use ApiPlatform\Metadata\ApiProperty;

final class ListEquipmentInput
{
    /** only the equipment of this category, see list_categories */
    public ?string $categoryId = null;

    #[ApiProperty(schema: ['type' => ['string', 'null'], 'enum' => ['quantity', 'pooled', 'individual', null]])]
    public ?string $processingMode = null;

    #[ApiProperty(schema: ['description' => 'the state of the equipment, or of at least one unit of a pooled equipment', 'type' => ['string', 'null'], 'enum' => ['planned', 'in_service', 'out_of_service', 'in_maintenance', 'missing', 'decommissioned', null]])]
    public ?string $state = null;

    /** only the equipment in this location, or with at least one unit there, see list_locations */
    public ?string $locationId = null;

    /** text searched in the name, the internal reference, the serial number, the location and its detail, the attribute values, and the labels, locations and attribute values of the units */
    public ?string $query = null;

    /** from 1, 25 equipment per page */
    public int $page = 1;
}
