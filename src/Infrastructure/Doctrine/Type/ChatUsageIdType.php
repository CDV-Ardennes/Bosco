<?php
declare(strict_types=1);

namespace App\Infrastructure\Doctrine\Type;

use App\Domain\Exception\ValueObjectException;
use App\Domain\ValueObject\Id\ChatUsageId;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDbalType;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Exception\InvalidType;
use Doctrine\DBAL\Types\Exception\ValueNotConvertible;
use Doctrine\DBAL\Types\GuidType;

#[AsDbalType(self::NAME)]
final class ChatUsageIdType extends GuidType
{
    public const string NAME = 'chat_usage_id';

    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        if (null === $value) {
            return null;
        }

        if ($value instanceof ChatUsageId) {
            return (string) $value;
        }

        throw InvalidType::new($value, self::NAME, ['null', ChatUsageId::class]);
    }

    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?ChatUsageId
    {
        if (null === $value || $value instanceof ChatUsageId) {
            return $value;
        }

        if (!\is_string($value)) {
            throw InvalidType::new($value, self::NAME, ['null', 'string', ChatUsageId::class]);
        }

        try {
            return new ChatUsageId($value);
        } catch (ValueObjectException $e) {
            throw ValueNotConvertible::new($value, self::NAME, $e->getMessage(), $e);
        }
    }
}
