<?php
declare(strict_types=1);

namespace App\Infrastructure\Doctrine\Type;

use App\Domain\ValueObject\Id\InventorySheetId;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDbalType;

/**
 * @extends AbstractIdType<InventorySheetId>
 */
#[AsDbalType(self::NAME)]
final class InventorySheetIdType extends AbstractIdType
{
    public const string NAME = 'inventory_sheet_id';

    protected function valueClass(): string
    {
        return InventorySheetId::class;
    }
}
