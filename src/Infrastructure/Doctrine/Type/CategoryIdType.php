<?php
declare(strict_types=1);

namespace App\Infrastructure\Doctrine\Type;

use App\Domain\ValueObject\Id\CategoryId;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDbalType;

/**
 * @extends AbstractIdType<CategoryId>
 */
#[AsDbalType(self::NAME)]
final class CategoryIdType extends AbstractIdType
{
    public const string NAME = 'category_id';

    protected function valueClass(): string
    {
        return CategoryId::class;
    }
}
