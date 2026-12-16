<?php
declare(strict_types=1);

namespace App\Infrastructure\Doctrine\Type;

use App\Domain\ValueObject\Id\ConversationId;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDbalType;

/**
 * @extends AbstractIdType<ConversationId>
 */
#[AsDbalType(self::NAME)]
final class ConversationIdType extends AbstractIdType
{
    public const string NAME = 'conversation_id';

    protected function valueClass(): string
    {
        return ConversationId::class;
    }
}
