<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Prompt;

use Mcp\Capability\Attribute\McpPrompt;
use Mcp\Schema\Content\PromptMessage;
use Mcp\Schema\Content\TextContent;
use Mcp\Schema\Enum\Role;

/**
 * Guides a model with vision through an inventory session, one photo of an item at a time (ADR 0021). The prompt
 * holds no data of the association: the tools read it and check the access.
 */
#[McpPrompt(
    name: 'inventory_from_photos',
    title: 'Inventory from photos',
    description: 'Run the inventory of one piece of equipment from photos of its items: read the mark on each item, match it to a unit, and record a sheet.',
)]
final readonly class InventoryFromPhotos
{
    /**
     * @param string $equipmentId the id of the equipment to inventory, as returned by list_equipment
     *
     * @return list<PromptMessage>
     */
    public function __invoke(string $equipmentId): array
    {
        return [new PromptMessage(Role::User, new TextContent(<<<TEXT
            Run the inventory of the equipment "{$equipmentId}" in Bosco, with the photos that I send.

            1. Call start_or_resume_inventory with this equipmentId. It returns the processing mode, the sheets
               already recorded, the remaining units and the url of the session. Tell me how many items remain.
            2. For each photo:
               - Pooled equipment: read the mark written, painted or sewn on the item, such as "M4" or "XL5". Match
                 it to the label of a remaining unit, without regard to case, spaces or dashes ("m 4" is "M4").
               - Individual equipment: check that the photo shows this equipment, with its serial number when it
                 is visible.
               - Quantity equipment: count the items that you see, and ask me to confirm the count.
               - When the mark is unreadable, ambiguous, or not in the remaining units, ask me. Never guess a
                 label, and never record a unit that you did not identify.
               - Describe the condition that you see. When the item looks damaged, tell me what you see and ask
                 me whether to record it out of service. Without my answer, record it as present.
            3. Call record_inventory_sheet with the inventoryId and the unitLabel (or the state, or the quantity),
               a short comment on what you saw, and the photo when your client can send its bytes. Record drafts:
               validate only when I ask for it. To correct a draft, call record_inventory_sheet again for the same
               item: the call replaces the result and the comment. To validate a draft that exists, call
               validate_inventory_sheet with its sheet id.
            4. After each sheet, tell me which units remain. When I tell you that a unit can't be found, record it
               with the result "missing", even when it was already missing. Never decide alone that a unit is missing.
            5. At the end, summarise the units found, the units out of service, the missing units, and the units
               that remain. You can't close the session: give me its url, where an admin closes it.

            Answer in my language, French by default.
            TEXT))];
    }
}
