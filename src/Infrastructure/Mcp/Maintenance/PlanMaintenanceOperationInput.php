<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Maintenance;

use ApiPlatform\Metadata\ApiProperty;

final class PlanMaintenanceOperationInput
{
    #[ApiProperty(required: true)]
    public string $equipmentId;

    /** pooled mode: the id of the unit; leave out unitId and unitLabel for the equipment as a whole */
    public ?string $unitId = null;

    /** pooled mode: the label of the unit, such as "M4", instead of unitId */
    public ?string $unitLabel = null;

    /** the name of the operation, such as "Vidange moteur" */
    #[ApiProperty(required: true)]
    public string $name;

    /** the planned day, Y-m-d */
    #[ApiProperty(required: true)]
    public string $date;

    /** such as "Commander le kit avant"; the default remark when the operation is done */
    public ?string $note = null;
}
