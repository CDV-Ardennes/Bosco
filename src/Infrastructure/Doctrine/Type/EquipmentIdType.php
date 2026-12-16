<?php
declare(strict_types=1);

namespace App\Infrastructure\Doctrine\Type;

use App\Domain\ValueObject\Id\EquipmentId;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDbalType;

/**
 * @extends AbstractIdType<EquipmentId>
 */
#[AsDbalType(self::NAME)]
final class EquipmentIdType extends AbstractIdType
{
    public const string NAME = 'equipment_id';

    protected function valueClass(): string
    {
        return EquipmentId::class;
    }
}
