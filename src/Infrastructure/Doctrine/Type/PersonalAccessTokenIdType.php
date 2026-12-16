<?php
declare(strict_types=1);

namespace App\Infrastructure\Doctrine\Type;

use App\Domain\ValueObject\Id\PersonalAccessTokenId;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDbalType;

/**
 * @extends AbstractIdType<PersonalAccessTokenId>
 */
#[AsDbalType(self::NAME)]
final class PersonalAccessTokenIdType extends AbstractIdType
{
    public const string NAME = 'personal_access_token_id';

    protected function valueClass(): string
    {
        return PersonalAccessTokenId::class;
    }
}
