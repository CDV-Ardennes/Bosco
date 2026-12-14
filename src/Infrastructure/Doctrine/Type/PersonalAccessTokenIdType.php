<?php
declare(strict_types=1);

namespace App\Infrastructure\Doctrine\Type;

use App\Domain\Exception\ValueObjectException;
use App\Domain\ValueObject\Id\PersonalAccessTokenId;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDbalType;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Exception\InvalidType;
use Doctrine\DBAL\Types\Exception\ValueNotConvertible;
use Doctrine\DBAL\Types\GuidType;

#[AsDbalType(self::NAME)]
final class PersonalAccessTokenIdType extends GuidType
{
    public const string NAME = 'personal_access_token_id';

    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        if (null === $value) {
            return null;
        }

        if ($value instanceof PersonalAccessTokenId) {
            return (string) $value;
        }

        throw InvalidType::new($value, self::NAME, ['null', PersonalAccessTokenId::class]);
    }

    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?PersonalAccessTokenId
    {
        if (null === $value || $value instanceof PersonalAccessTokenId) {
            return $value;
        }

        if (!\is_string($value)) {
            throw InvalidType::new($value, self::NAME, ['null', 'string', PersonalAccessTokenId::class]);
        }

        try {
            return new PersonalAccessTokenId($value);
        } catch (ValueObjectException $e) {
            throw ValueNotConvertible::new($value, self::NAME, $e->getMessage(), $e);
        }
    }
}
