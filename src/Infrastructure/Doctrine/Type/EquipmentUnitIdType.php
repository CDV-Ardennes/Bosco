<?php
declare(strict_types=1);

namespace App\Infrastructure\Doctrine\Type;

use App\Domain\ValueObject\Id\EquipmentUnitId;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDbalType;

/**
 * @extends AbstractIdType<EquipmentUnitId>
 */
#[AsDbalType(self::NAME)]
final class EquipmentUnitIdType extends AbstractIdType
{
    public const string NAME = 'equipment_unit_id';

    protected function valueClass(): string
    {
        return EquipmentUnitId::class;
    }
}
