<?php
declare(strict_types=1);

namespace App\Infrastructure\Doctrine\Type;

use App\Domain\Exception\ValueObjectException;
use App\Domain\ValueObject\Rna;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDbalType;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Exception\InvalidType;
use Doctrine\DBAL\Types\Exception\ValueNotConvertible;
use Doctrine\DBAL\Types\StringType;

#[AsDbalType(self::NAME)]
final class RnaType extends StringType
{
    public const string NAME = 'rna';

    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        if (null === $value) {
            return null;
        }

        if ($value instanceof Rna) {
            return $value->value;
        }

        throw InvalidType::new($value, self::NAME, ['null', Rna::class]);
    }

    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?Rna
    {
        if (null === $value || $value instanceof Rna) {
            return $value;
        }

        if (!\is_string($value)) {
            throw InvalidType::new($value, self::NAME, ['null', 'string', Rna::class]);
        }

        try {
            return new Rna($value);
        } catch (ValueObjectException $e) {
            throw ValueNotConvertible::new($value, self::NAME, $e->getMessage(), $e);
        }
    }
}
