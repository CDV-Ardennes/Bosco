<?php
declare(strict_types=1);

namespace App\Infrastructure\Doctrine\Type;

use App\Domain\ValueObject\Id\NotificationId;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDbalType;

/**
 * @extends AbstractIdType<NotificationId>
 */
#[AsDbalType(self::NAME)]
final class NotificationIdType extends AbstractIdType
{
    public const string NAME = 'notification_id';

    protected function valueClass(): string
    {
        return NotificationId::class;
    }
}
