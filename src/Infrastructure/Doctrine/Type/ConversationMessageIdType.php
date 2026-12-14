<?php
declare(strict_types=1);

namespace App\Infrastructure\Doctrine\Type;

use App\Domain\Exception\ValueObjectException;
use App\Domain\ValueObject\Id\ConversationMessageId;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDbalType;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Exception\InvalidType;
use Doctrine\DBAL\Types\Exception\ValueNotConvertible;
use Doctrine\DBAL\Types\GuidType;

#[AsDbalType(self::NAME)]
final class ConversationMessageIdType extends GuidType
{
    public const string NAME = 'conversation_message_id';

    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        if (null === $value) {
            return null;
        }

        if ($value instanceof ConversationMessageId) {
            return (string) $value;
        }

        throw InvalidType::new($value, self::NAME, ['null', ConversationMessageId::class]);
    }

    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?ConversationMessageId
    {
        if (null === $value || $value instanceof ConversationMessageId) {
            return $value;
        }

        if (!\is_string($value)) {
            throw InvalidType::new($value, self::NAME, ['null', 'string', ConversationMessageId::class]);
        }

        try {
            return new ConversationMessageId($value);
        } catch (ValueObjectException $e) {
            throw ValueNotConvertible::new($value, self::NAME, $e->getMessage(), $e);
        }
    }
}
