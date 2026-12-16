<?php
declare(strict_types=1);

namespace App\Infrastructure\Doctrine\Type;

use App\Domain\ValueObject\Siret;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDbalType;

/**
 * @extends AbstractStringValueType<Siret>
 */
#[AsDbalType(self::NAME)]
final class SiretType extends AbstractStringValueType
{
    public const string NAME = 'siret';

    protected function valueClass(): string
    {
        return Siret::class;
    }
}
