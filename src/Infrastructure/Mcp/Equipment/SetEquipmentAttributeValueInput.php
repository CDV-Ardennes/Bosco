<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Equipment;

use ApiPlatform\Metadata\ApiProperty;

/**
 * One value of set_equipment_attributes.
 */
final class SetEquipmentAttributeValueInput
{
    /** the name of an attribute of the category, such as "Filtre à huile" */
    #[ApiProperty(required: true)]
    public string $name;

    #[ApiProperty(required: true, schema: ['description' => 'the value; null or an empty text removes it', 'type' => ['string', 'number', 'boolean', 'null']])]
    public string|int|float|bool|null $value;
}
