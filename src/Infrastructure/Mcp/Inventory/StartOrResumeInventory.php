<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Inventory;

use ApiPlatform\Metadata\McpTool;
use App\Infrastructure\Security\AssociationVoter;

#[McpTool(
    name: 'start_or_resume_inventory',
    description: 'Starts an inventory session on a piece of equipment, or resumes its session in progress (association admins only). Returns the session id, the sheets already recorded and the units that remain to inventory (pooled mode). A decommissioned item cannot be inventoried.',
    annotations: ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true],
    security: 'is_granted("'.AssociationVoter::ADMIN.'", user.association)',
    input: StartOrResumeInventoryInput::class,
    processor: StartOrResumeInventoryProcessor::class,
)]
final readonly class StartOrResumeInventory
{
    public function __construct(public InventoryView $inventory)
    {
    }
}
