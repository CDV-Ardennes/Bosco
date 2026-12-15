<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Maintenance;

use ApiPlatform\Metadata\McpTool;
use App\Infrastructure\Security\AssociationVoter;

#[McpTool(
    name: 'record_maintenance',
    description: 'Records a maintenance that is done, on a piece of equipment, or on one unit of a pooled equipment (association admins only): its date (today or before), its performer, an optional comment, and at least one operation. plannedOperations are planned operations of the same item that were done, by id (see list_maintenance): they take the date of the maintenance, and keep their note as remark unless a remark is given. extraOperations are operations that were not planned. Costs are in euro cents. The performer is the member of the token unless performerName gives another name, such as a garage. The maintenance doesn\'t change the state of the equipment. Returns the maintenance.',
    annotations: ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false],
    security: 'is_granted("'.AssociationVoter::ADMIN.'", user.association)',
    input: RecordMaintenanceInput::class,
    processor: RecordMaintenanceProcessor::class,
)]
final readonly class RecordMaintenance
{
    public function __construct(public MaintenanceView $maintenance)
    {
    }
}
