<?php
declare(strict_types=1);

namespace App\Domain\Model;

enum InventoryStatus: string
{
    case InProgress = 'in_progress';
    case Closed = 'closed';
}
