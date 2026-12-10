<?php
declare(strict_types=1);

namespace App\Domain\ValueObject;

use App\Domain\Exception\ValueObjectException;

/**
 * Custom host name of an association, such as "materiel.club-voile.fr".
 */
final readonly class Host
{
    public private(set) string $value;

    public function __construct(string $value)
    {
        $normalized = strtolower(trim($value));

        if ('' === $normalized || !filter_var($normalized, \FILTER_VALIDATE_DOMAIN, \FILTER_FLAG_HOSTNAME)) {
            throw new ValueObjectException($value, 'Invalid host name');
        }

        $this->value = $normalized;
    }
}
