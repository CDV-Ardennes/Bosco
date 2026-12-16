<?php
declare(strict_types=1);

namespace App\Infrastructure\Doctrine\Type;

use App\Domain\ValueObject\Rna;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDbalType;

/**
 * @extends AbstractStringValueType<Rna>
 */
#[AsDbalType(self::NAME)]
final class RnaType extends AbstractStringValueType
{
    public const string NAME = 'rna';

    protected function valueClass(): string
    {
        return Rna::class;
    }
}
