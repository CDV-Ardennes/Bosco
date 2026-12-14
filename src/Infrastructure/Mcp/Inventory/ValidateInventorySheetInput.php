<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Inventory;

use ApiPlatform\Metadata\ApiProperty;

final class ValidateInventorySheetInput
{
    /** the id of the session in progress, see start_or_resume_inventory */
    #[ApiProperty(required: true)]
    public string $inventoryId;

    /** the id of the draft sheet */
    #[ApiProperty(required: true)]
    public string $sheetId;
}
