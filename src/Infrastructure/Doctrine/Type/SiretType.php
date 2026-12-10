<?php
declare(strict_types=1);

namespace App\Infrastructure\Doctrine\Type;

use App\Domain\Exception\ValueObjectException;
use App\Domain\ValueObject\Siret;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDbalType;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Exception\InvalidType;
use Doctrine\DBAL\Types\Exception\ValueNotConvertible;
use Doctrine\DBAL\Types\StringType;

#[AsDbalType(self::NAME)]
final class SiretType extends StringType
{
    public const string NAME = 'siret';

    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        if (null === $value) {
            return null;
        }

        if ($value instanceof Siret) {
            return $value->value;
        }

        throw InvalidType::new($value, self::NAME, ['null', Siret::class]);
    }

    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?Siret
    {
        if (null === $value || $value instanceof Siret) {
            return $value;
        }

        if (!\is_string($value)) {
            throw InvalidType::new($value, self::NAME, ['null', 'string', Siret::class]);
        }

        try {
            return new Siret($value);
        } catch (ValueObjectException $e) {
            throw ValueNotConvertible::new($value, self::NAME, $e->getMessage(), $e);
        }
    }
}
