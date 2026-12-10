<?php
declare(strict_types=1);

namespace App\Infrastructure\Doctrine\Type;

use App\Domain\Exception\ValueObjectException;
use App\Domain\ValueObject\Slug;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDbalType;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Exception\InvalidType;
use Doctrine\DBAL\Types\Exception\ValueNotConvertible;
use Doctrine\DBAL\Types\StringType;

#[AsDbalType(self::NAME)]
final class SlugType extends StringType
{
    public const string NAME = 'slug';

    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        if (null === $value) {
            return null;
        }

        if ($value instanceof Slug) {
            return $value->value;
        }

        throw InvalidType::new($value, self::NAME, ['null', Slug::class]);
    }

    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?Slug
    {
        if (null === $value || $value instanceof Slug) {
            return $value;
        }

        if (!\is_string($value)) {
            throw InvalidType::new($value, self::NAME, ['null', 'string', Slug::class]);
        }

        try {
            return new Slug($value);
        } catch (ValueObjectException $e) {
            throw ValueNotConvertible::new($value, self::NAME, $e->getMessage(), $e);
        }
    }
}
