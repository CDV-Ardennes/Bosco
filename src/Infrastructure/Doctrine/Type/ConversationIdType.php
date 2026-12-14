<?php
declare(strict_types=1);

namespace App\Infrastructure\Doctrine\Type;

use App\Domain\Exception\ValueObjectException;
use App\Domain\ValueObject\Id\ConversationId;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDbalType;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Exception\InvalidType;
use Doctrine\DBAL\Types\Exception\ValueNotConvertible;
use Doctrine\DBAL\Types\GuidType;

#[AsDbalType(self::NAME)]
final class ConversationIdType extends GuidType
{
    public const string NAME = 'conversation_id';

    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        if (null === $value) {
            return null;
        }

        if ($value instanceof ConversationId) {
            return (string) $value;
        }

        throw InvalidType::new($value, self::NAME, ['null', ConversationId::class]);
    }

    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?ConversationId
    {
        if (null === $value || $value instanceof ConversationId) {
            return $value;
        }

        if (!\is_string($value)) {
            throw InvalidType::new($value, self::NAME, ['null', 'string', ConversationId::class]);
        }

        try {
            return new ConversationId($value);
        } catch (ValueObjectException $e) {
            throw ValueNotConvertible::new($value, self::NAME, $e->getMessage(), $e);
        }
    }
}
