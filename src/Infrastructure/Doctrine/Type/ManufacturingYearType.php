<?php
declare(strict_types=1);

namespace App\Infrastructure\Doctrine\Type;

use App\Domain\Exception\ValueObjectException;
use App\Domain\ValueObject\ManufacturingYear;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDbalType;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Exception\InvalidType;
use Doctrine\DBAL\Types\Exception\ValueNotConvertible;
use Doctrine\DBAL\Types\StringType;

#[AsDbalType(self::NAME)]
final class ManufacturingYearType extends StringType
{
    public const string NAME = 'manufacturing_year';

    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        if (null === $value) {
            return null;
        }

        if ($value instanceof ManufacturingYear) {
            return $value->value;
        }

        throw InvalidType::new($value, self::NAME, ['null', ManufacturingYear::class]);
    }

    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?ManufacturingYear
    {
        if (null === $value || $value instanceof ManufacturingYear) {
            return $value;
        }

        if (!\is_string($value)) {
            throw InvalidType::new($value, self::NAME, ['null', 'string', ManufacturingYear::class]);
        }

        try {
            return new ManufacturingYear($value);
        } catch (ValueObjectException $e) {
            throw ValueNotConvertible::new($value, self::NAME, $e->getMessage(), $e);
        }
    }
}
