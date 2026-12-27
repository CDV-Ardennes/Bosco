<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\UsageGuide;

use ApiPlatform\Metadata\ApiProperty;

final class ReadUsageGuideInput
{
    /** the id of the equipment, see list_equipment */
    #[ApiProperty(required: true)]
    public string $equipmentId;
}
