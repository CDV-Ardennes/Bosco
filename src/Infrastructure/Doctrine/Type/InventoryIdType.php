<?php
declare(strict_types=1);

namespace App\Infrastructure\Doctrine\Type;

use App\Domain\ValueObject\Id\InventoryId;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDbalType;

/**
 * @extends AbstractIdType<InventoryId>
 */
#[AsDbalType(self::NAME)]
final class InventoryIdType extends AbstractIdType
{
    public const string NAME = 'inventory_id';

    protected function valueClass(): string
    {
        return InventoryId::class;
    }
}
