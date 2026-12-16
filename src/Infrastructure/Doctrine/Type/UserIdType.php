<?php
declare(strict_types=1);

namespace App\Infrastructure\Doctrine\Type;

use App\Domain\ValueObject\Id\UserId;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDbalType;

/**
 * @extends AbstractIdType<UserId>
 */
#[AsDbalType(self::NAME)]
final class UserIdType extends AbstractIdType
{
    public const string NAME = 'user_id';

    protected function valueClass(): string
    {
        return UserId::class;
    }
}
