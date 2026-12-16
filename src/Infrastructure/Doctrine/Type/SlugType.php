<?php
declare(strict_types=1);

namespace App\Infrastructure\Doctrine\Type;

use App\Domain\ValueObject\Slug;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDbalType;

/**
 * @extends AbstractStringValueType<Slug>
 */
#[AsDbalType(self::NAME)]
final class SlugType extends AbstractStringValueType
{
    public const string NAME = 'slug';

    protected function valueClass(): string
    {
        return Slug::class;
    }
}
