<?php
declare(strict_types=1);

namespace App\Infrastructure\Doctrine\Type;

use App\Domain\Exception\ValueObjectException;
use App\Domain\ValueObject\Id\CategoryId;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDbalType;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Exception\InvalidType;
use Doctrine\DBAL\Types\Exception\ValueNotConvertible;
use Doctrine\DBAL\Types\GuidType;

#[AsDbalType(self::NAME)]
final class CategoryIdType extends GuidType
{
    public const string NAME = 'category_id';

    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        if (null === $value) {
            return null;
        }

        if ($value instanceof CategoryId) {
            return (string) $value;
        }

        throw InvalidType::new($value, self::NAME, ['null', CategoryId::class]);
    }

    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?CategoryId
    {
        if (null === $value || $value instanceof CategoryId) {
            return $value;
        }

        if (!\is_string($value)) {
            throw InvalidType::new($value, self::NAME, ['null', 'string', CategoryId::class]);
        }

        try {
            return new CategoryId($value);
        } catch (ValueObjectException $e) {
            throw ValueNotConvertible::new($value, self::NAME, $e->getMessage(), $e);
        }
    }
}
