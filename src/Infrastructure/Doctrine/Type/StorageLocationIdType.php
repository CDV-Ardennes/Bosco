<?php
declare(strict_types=1);

namespace App\Infrastructure\Doctrine\Type;

use App\Domain\ValueObject\Id\StorageLocationId;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDbalType;

/**
 * @extends AbstractIdType<StorageLocationId>
 */
#[AsDbalType(self::NAME)]
final class StorageLocationIdType extends AbstractIdType
{
    public const string NAME = 'storage_location_id';

    protected function valueClass(): string
    {
        return StorageLocationId::class;
    }
}
