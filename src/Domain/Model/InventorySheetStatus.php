<?php
declare(strict_types=1);

namespace App\Domain\Model;

/**
 * A draft changes nothing on the equipment. A validated sheet has changed it, and is final.
 */
enum InventorySheetStatus: string
{
    case Draft = 'draft';
    case Validated = 'validated';
}
