<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Maintenance;

final class ListMaintenanceInput
{
    /** only the maintenance of this equipment and of its units, see list_equipment */
    public ?string $equipmentId = null;

    /** from 1, 25 maintenances per page; the planned operations are all on every page */
    public int $page = 1;
}
