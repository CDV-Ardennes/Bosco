<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Maintenance;

use ApiPlatform\Metadata\McpTool;
use App\Infrastructure\Security\AssociationVoter;

#[McpTool(
    name: 'list_maintenance',
    description: 'Lists the maintenance of the association, or of one equipment and its units (association admins only): every planned operation, sorted by date, with "overdue" when its date is before today, and the done maintenances, the latest first, 25 per page, with their performer, their operations (remark and cost in euro cents) and their total cost.',
    annotations: ['readOnlyHint' => true],
    security: 'is_granted("'.AssociationVoter::ADMIN.'", user.association)',
    input: ListMaintenanceInput::class,
    processor: ListMaintenanceProcessor::class,
)]
final readonly class ListMaintenance
{
    /**
     * @param list<PlannedOperationView> $plannedOperations
     * @param list<MaintenanceView>      $maintenances
     */
    public function __construct(
        public array $plannedOperations,
        public array $maintenances,
        /** the page of the maintenances */
        public int $page,
        public int $pageCount,
        /** the number of maintenances */
        public int $total,
    ) {
    }
}
