<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Equipment;

use ApiPlatform\Metadata\ApiProperty;

final class GetEquipmentInput
{
    /** the id of the equipment, see list_equipment */
    #[ApiProperty(required: true)]
    public string $equipmentId;
}
