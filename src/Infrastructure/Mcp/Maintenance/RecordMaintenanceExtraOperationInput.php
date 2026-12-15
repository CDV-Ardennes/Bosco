<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Maintenance;

use ApiPlatform\Metadata\ApiProperty;

/**
 * An operation of the maintenance that was not planned.
 */
final class RecordMaintenanceExtraOperationInput
{
    /** such as "Bougies" */
    #[ApiProperty(required: true)]
    public string $name;

    public ?string $remark = null;

    /** in euro cents */
    public ?int $cost = null;
}
