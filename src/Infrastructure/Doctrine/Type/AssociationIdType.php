<?php
declare(strict_types=1);

namespace App\Infrastructure\Doctrine\Type;

use App\Domain\Exception\ValueObjectException;
use App\Domain\ValueObject\Id\AssociationId;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDbalType;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Exception\InvalidType;
use Doctrine\DBAL\Types\Exception\ValueNotConvertible;
use Doctrine\DBAL\Types\GuidType;

#[AsDbalType(self::NAME)]
final class AssociationIdType extends GuidType
{
    public const string NAME = 'association_id';

    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        if (null === $value) {
            return null;
        }

        if ($value instanceof AssociationId) {
            return (string) $value;
        }

        throw InvalidType::new($value, self::NAME, ['null', AssociationId::class]);
    }

    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?AssociationId
    {
        if (null === $value || $value instanceof AssociationId) {
            return $value;
        }

        if (!\is_string($value)) {
            throw InvalidType::new($value, self::NAME, ['null', 'string', AssociationId::class]);
        }

        try {
            return new AssociationId($value);
        } catch (ValueObjectException $e) {
            throw ValueNotConvertible::new($value, self::NAME, $e->getMessage(), $e);
        }
    }
}
