<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Maintenance;

use ApiPlatform\Metadata\ApiProperty;

final class RecordMaintenanceInput
{
    #[ApiProperty(required: true)]
    public string $equipmentId;

    /** pooled mode: the id of the unit; leave out unitId and unitLabel for the equipment as a whole */
    public ?string $unitId = null;

    /** pooled mode: the label of the unit, such as "M4", instead of unitId */
    public ?string $unitLabel = null;

    /** the day of the work, Y-m-d, today or before */
    #[ApiProperty(required: true)]
    public string $date;

    /** a performer who is not the member of the token, such as "Garage Marine 08"; leave out when the member did the work */
    public ?string $performerName = null;

    public ?string $comment = null;

    /**
     * The tool provider maps the top level only, so the items arrive as arrays, already checked against the schema.
     *
     * @var list<RecordMaintenancePlannedOperationInput>
     */
    public array $plannedOperations = [];

    /**
     * @var list<RecordMaintenanceExtraOperationInput>
     */
    public array $extraOperations = [];
}
