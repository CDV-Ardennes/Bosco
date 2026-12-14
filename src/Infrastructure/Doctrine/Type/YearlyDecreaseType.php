<?php
declare(strict_types=1);

namespace App\Infrastructure\Doctrine\Type;

use App\Domain\Exception\ValueObjectException;
use App\Domain\ValueObject\YearlyDecrease;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDbalType;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Exception\InvalidType;
use Doctrine\DBAL\Types\Exception\ValueNotConvertible;
use Doctrine\DBAL\Types\Type;

#[AsDbalType(self::NAME)]
final class YearlyDecreaseType extends Type
{
    public const string NAME = 'yearly_decrease';

    public function getSQLDeclaration(array $column, AbstractPlatform $platform): string
    {
        return $platform->getDecimalTypeDeclarationSQL($column);
    }

    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        if (null === $value) {
            return null;
        }

        if ($value instanceof YearlyDecrease) {
            return $value->value;
        }

        throw InvalidType::new($value, self::NAME, ['null', YearlyDecrease::class]);
    }

    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?YearlyDecrease
    {
        if (null === $value || $value instanceof YearlyDecrease) {
            return $value;
        }

        // Some drivers return a decimal as a float or an int.
        if (\is_float($value) || \is_int($value)) {
            $value = (string) $value;
        }
        if (!\is_string($value)) {
            throw InvalidType::new($value, self::NAME, ['null', 'string', YearlyDecrease::class]);
        }

        try {
            return new YearlyDecrease($value);
        } catch (ValueObjectException $e) {
            throw ValueNotConvertible::new($value, self::NAME, $e->getMessage(), $e);
        }
    }
}
