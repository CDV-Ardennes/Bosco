<?php
declare(strict_types=1);

namespace App\Infrastructure\Doctrine\Type;

use App\Domain\ValueObject\Id\ChatUsageId;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDbalType;

/**
 * @extends AbstractIdType<ChatUsageId>
 */
#[AsDbalType(self::NAME)]
final class ChatUsageIdType extends AbstractIdType
{
    public const string NAME = 'chat_usage_id';

    protected function valueClass(): string
    {
        return ChatUsageId::class;
    }
}
