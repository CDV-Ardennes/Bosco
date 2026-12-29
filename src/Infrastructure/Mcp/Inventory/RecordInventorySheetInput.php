<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Inventory;

use ApiPlatform\Metadata\ApiProperty;

final class RecordInventorySheetInput
{
    public const string PRESENT = 'present';
    public const string OUT_OF_SERVICE = 'out_of_service';
    public const string MISSING = 'missing';

    /** the id of the session in progress, see start_or_resume_inventory */
    #[ApiProperty(required: true)]
    public string $inventoryId;

    /** pooled mode only: the id of the unit */
    public ?string $unitId = null;

    /** pooled mode only: the label of the unit, such as "M4", instead of unitId */
    public ?string $unitLabel = null;

    #[ApiProperty(schema: ['description' => 'pooled and individual modes: present (no change, or back in service for a missing item), out_of_service or missing (also for an item that is already missing), present by default', 'type' => ['string', 'null'], 'enum' => [self::PRESENT, self::OUT_OF_SERVICE, self::MISSING, null]])]
    public ?string $result = null;

    #[ApiProperty(schema: ['description' => 'individual mode only: the state found, instead of result', 'type' => ['string', 'null'], 'enum' => ['planned', 'in_service', 'out_of_service', 'in_maintenance', 'missing', 'decommissioned', null]])]
    public ?string $state = null;

    /** quantity mode only, required: the counted quantity */
    public ?int $quantity = null;

    /** what was seen, such as the condition of the item. It replaces the comment of a draft: without it, the draft has no comment */
    public ?string $comment = null;

    /** a JPEG, PNG, WebP or HEIC photo of up to 10 MB, in base64. A draft keeps its photo when the call has none */
    public ?string $photoBase64 = null;

    /** validate the sheet and apply it to the equipment at once; false records a draft that an admin reviews */
    public bool $validate = false;
}
