<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Maintenance;

use ApiPlatform\Metadata\ApiProperty;

/**
 * A planned operation that was done in the maintenance.
 */
final class RecordMaintenancePlannedOperationInput
{
    /** the id of the planned operation, see list_maintenance */
    #[ApiProperty(required: true)]
    public string $id;

    /** replaces the note of the planned operation; leave out to keep the note */
    public ?string $remark = null;

    /** in euro cents */
    public ?int $cost = null;
}
