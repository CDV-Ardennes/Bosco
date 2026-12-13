<?php
declare(strict_types=1);

namespace App\Infrastructure\Doctrine\Type;

use App\Domain\Exception\ValueObjectException;
use App\Domain\ValueObject\Id\EquipmentUnitId;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDbalType;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Exception\InvalidType;
use Doctrine\DBAL\Types\Exception\ValueNotConvertible;
use Doctrine\DBAL\Types\GuidType;

#[AsDbalType(self::NAME)]
final class EquipmentUnitIdType extends GuidType
{
    public const string NAME = 'equipment_unit_id';

    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        if (null === $value) {
            return null;
        }

        if ($value instanceof EquipmentUnitId) {
            return (string) $value;
        }

        throw InvalidType::new($value, self::NAME, ['null', EquipmentUnitId::class]);
    }

    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?EquipmentUnitId
    {
        if (null === $value || $value instanceof EquipmentUnitId) {
            return $value;
        }

        if (!\is_string($value)) {
            throw InvalidType::new($value, self::NAME, ['null', 'string', EquipmentUnitId::class]);
        }

        try {
            return new EquipmentUnitId($value);
        } catch (ValueObjectException $e) {
            throw ValueNotConvertible::new($value, self::NAME, $e->getMessage(), $e);
        }
    }
}
