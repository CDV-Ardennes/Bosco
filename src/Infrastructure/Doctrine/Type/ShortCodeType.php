<?php
declare(strict_types=1);

namespace App\Infrastructure\Doctrine\Type;

use App\Domain\ValueObject\ShortCode;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDbalType;

/**
 * @extends AbstractStringValueType<ShortCode>
 */
#[AsDbalType(self::NAME)]
final class ShortCodeType extends AbstractStringValueType
{
    public const string NAME = 'short_code';

    protected function valueClass(): string
    {
        return ShortCode::class;
    }
}
