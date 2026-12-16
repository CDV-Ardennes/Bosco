<?php
declare(strict_types=1);

namespace App\Infrastructure\Doctrine\Type;

use App\Domain\ValueObject\ManufacturingYear;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDbalType;

/**
 * @extends AbstractStringValueType<ManufacturingYear>
 */
#[AsDbalType(self::NAME)]
final class ManufacturingYearType extends AbstractStringValueType
{
    public const string NAME = 'manufacturing_year';

    protected function valueClass(): string
    {
        return ManufacturingYear::class;
    }
}
