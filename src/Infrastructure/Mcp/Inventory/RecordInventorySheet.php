<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Inventory;

use ApiPlatform\Metadata\McpTool;
use App\Infrastructure\Security\AssociationVoter;

#[McpTool(
    name: 'record_inventory_sheet',
    description: 'Records the sheet of one item in an inventory session in progress (association admins only): the counted quantity (quantity mode), the result of a unit found by its id or label (pooled mode), or the state of the equipment (individual mode), with an optional comment and photo. A draft by default; a validated sheet changes the equipment at once. Returns the sheet and the items that remain.',
    annotations: ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false],
    security: 'is_granted("'.AssociationVoter::ADMIN.'", user.association)',
    input: RecordInventorySheetInput::class,
    processor: RecordInventorySheetProcessor::class,
)]
final readonly class RecordInventorySheet
{
    public function __construct(
        public SheetView $sheet,
        public InventoryView $inventory,
    ) {
    }
}
