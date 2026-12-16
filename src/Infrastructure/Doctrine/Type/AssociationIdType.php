<?php
declare(strict_types=1);

namespace App\Infrastructure\Doctrine\Type;

use App\Domain\ValueObject\Id\AssociationId;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDbalType;

/**
 * @extends AbstractIdType<AssociationId>
 */
#[AsDbalType(self::NAME)]
final class AssociationIdType extends AbstractIdType
{
    public const string NAME = 'association_id';

    protected function valueClass(): string
    {
        return AssociationId::class;
    }
}
