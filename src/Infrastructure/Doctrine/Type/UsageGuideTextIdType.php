<?php
declare(strict_types=1);

namespace App\Infrastructure\Doctrine\Type;

use App\Domain\ValueObject\Id\UsageGuideTextId;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDbalType;

/**
 * @extends AbstractIdType<UsageGuideTextId>
 */
#[AsDbalType(self::NAME)]
final class UsageGuideTextIdType extends AbstractIdType
{
    public const string NAME = 'usage_guide_text_id';

    protected function valueClass(): string
    {
        return UsageGuideTextId::class;
    }
}
