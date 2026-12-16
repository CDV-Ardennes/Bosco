<?php
declare(strict_types=1);

namespace App\Infrastructure\Doctrine\Type;

use App\Domain\ValueObject\Email;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDbalType;

/**
 * @extends AbstractStringValueType<Email>
 */
#[AsDbalType(self::NAME)]
final class EmailType extends AbstractStringValueType
{
    public const string NAME = 'email';

    protected function valueClass(): string
    {
        return Email::class;
    }
}
