<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Inventory;

use ApiPlatform\Metadata\McpTool;
use App\Infrastructure\Security\AssociationVoter;

#[McpTool(
    name: 'validate_inventory_sheet',
    description: 'Validates a draft sheet of an inventory session in progress (association admins only), and applies its result to the equipment at once. The sheet ids are in the "sheets" of start_or_resume_inventory and record_inventory_sheet. This tool validates one sheet, it does not close the session: an admin closes it at the url of the session. Returns the sheet, the items that remain and this url.',
    annotations: ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false],
    security: 'is_granted("'.AssociationVoter::ADMIN.'", user.association)',
    input: ValidateInventorySheetInput::class,
    processor: ValidateInventorySheetProcessor::class,
)]
final readonly class ValidateInventorySheet
{
    public function __construct(
        public SheetView $sheet,
        public InventoryView $inventory,
    ) {
    }
}
