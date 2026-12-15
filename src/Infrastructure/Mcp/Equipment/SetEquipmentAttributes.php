<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Equipment;

use ApiPlatform\Metadata\McpTool;
use App\Infrastructure\Security\AssociationVoter;

/**
 * Returns the view of get_equipment, so the client sees the values of the equipment and of its units.
 */
#[McpTool(
    name: 'set_equipment_attributes',
    description: 'Sets the values of the custom attributes of a piece of equipment, or of one unit of a pooled equipment (association admins only), by attribute name: list_categories gives the attributes of each category with their types. A unit value replaces the equipment value for this unit. A value is a text; a number (comma or dot as decimal separator); a date as yyyy-mm-dd or dd/mm/yyyy; yes/no as true, false, "oui" or "non"; or an http(s) URL. null or an empty text removes the value. The attributes that are not listed keep their values. The attributes themselves are defined in the web pages only. Returns the equipment as get_equipment does.',
    annotations: ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true],
    security: 'is_granted("'.AssociationVoter::ADMIN.'", user.association)',
    input: SetEquipmentAttributesInput::class,
    processor: SetEquipmentAttributesProcessor::class,
    output: GetEquipment::class,
)]
final readonly class SetEquipmentAttributes
{
}
