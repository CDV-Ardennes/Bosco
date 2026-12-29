<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Inventory;

use ApiPlatform\Metadata\McpTool;
use App\Infrastructure\Security\AssociationVoter;

#[McpTool(
    name: 'record_inventory_sheet',
    description: 'Records the sheet of one item in an inventory session in progress (association admins only): the counted quantity (quantity mode), the result of a unit found by its id or label (pooled mode), or the result or the state of the equipment (individual mode), with an optional comment and photo. An argument that the mode does not use is refused. A draft by default; a validated sheet changes the equipment at once. When the item already has a draft, the call replaces its result and its comment; a validated sheet is final. A unit that was already missing needs a sheet too: record it as missing again. Returns the sheet, the items that remain and the url of the session, where an admin closes it: no tool closes a session.',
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
