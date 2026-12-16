<?php
declare(strict_types=1);

namespace App\Infrastructure\Doctrine\Type;

use App\Domain\ValueObject\Id\ConversationMessageId;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDbalType;

/**
 * @extends AbstractIdType<ConversationMessageId>
 */
#[AsDbalType(self::NAME)]
final class ConversationMessageIdType extends AbstractIdType
{
    public const string NAME = 'conversation_message_id';

    protected function valueClass(): string
    {
        return ConversationMessageId::class;
    }
}
