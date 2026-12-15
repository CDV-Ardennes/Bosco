<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Equipment;

use ApiPlatform\Metadata\ApiProperty;

final class SetEquipmentAttributesInput
{
    /** the id of the equipment, see list_equipment */
    #[ApiProperty(required: true)]
    public string $equipmentId;

    /** pooled mode: the id of the unit whose values replace the ones of the equipment */
    public ?string $unitId = null;

    /** pooled mode: the label of the unit, such as "M4", instead of unitId */
    public ?string $unitLabel = null;

    /**
     * The tool provider maps the top level only, so the values arrive as arrays, already checked against the schema.
     *
     * @var list<SetEquipmentAttributeValueInput>
     */
    #[ApiProperty(required: true)]
    public array $values;
}
