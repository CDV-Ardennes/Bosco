<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Maintenance;

use ApiPlatform\Metadata\McpTool;
use App\Infrastructure\Security\AssociationVoter;

#[McpTool(
    name: 'plan_maintenance_operation',
    description: 'Plans a maintenance operation, such as "Vidange moteur", on a piece of equipment, or on one unit of a pooled equipment (association admins only). A pooled equipment takes the unitId or the unitLabel of the unit, or neither for the equipment as a whole. The date can be in the past: the operation is then overdue. Use the names that list_maintenance returns when the operation is the same. Returns the planned operation.',
    annotations: ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false],
    security: 'is_granted("'.AssociationVoter::ADMIN.'", user.association)',
    input: PlanMaintenanceOperationInput::class,
    processor: PlanMaintenanceOperationProcessor::class,
)]
final readonly class PlanMaintenanceOperation
{
    public function __construct(public PlannedOperationView $plannedOperation)
    {
    }
}
