<?php
declare(strict_types=1);

namespace App\Infrastructure\Doctrine\Type;

use App\Domain\Exception\ValueObjectException;
use App\Domain\ValueObject\Id\EquipmentId;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDbalType;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Exception\InvalidType;
use Doctrine\DBAL\Types\Exception\ValueNotConvertible;
use Doctrine\DBAL\Types\GuidType;

#[AsDbalType(self::NAME)]
final class EquipmentIdType extends GuidType
{
    public const string NAME = 'equipment_id';

    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        if (null === $value) {
            return null;
        }

        if ($value instanceof EquipmentId) {
            return (string) $value;
        }

        throw InvalidType::new($value, self::NAME, ['null', EquipmentId::class]);
    }

    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?EquipmentId
    {
        if (null === $value || $value instanceof EquipmentId) {
            return $value;
        }

        if (!\is_string($value)) {
            throw InvalidType::new($value, self::NAME, ['null', 'string', EquipmentId::class]);
        }

        try {
            return new EquipmentId($value);
        } catch (ValueObjectException $e) {
            throw ValueNotConvertible::new($value, self::NAME, $e->getMessage(), $e);
        }
    }
}
