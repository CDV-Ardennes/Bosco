<?php
declare(strict_types=1);

namespace App\Domain\ValueObject;

use App\Domain\Exception\ValueObjectException;

/**
 * SIRET number: 14 digits with a Luhn check digit.
 */
final readonly class Siret
{
    // The establishments of La Poste share this SIREN, and their SIRET doesn't pass the Luhn check.
    // Their rule is that the sum of the 14 digits is a multiple of 5.
    private const string LA_POSTE_SIREN = '356000000';

    public private(set) string $value;

    public function __construct(string $value)
    {
        $normalized = str_replace(' ', '', $value);

        if (!preg_match('/^[0-9]{14}$/', $normalized) || !self::hasValidChecksum($normalized)) {
            throw new ValueObjectException($value, 'Invalid SIRET number');
        }

        $this->value = $normalized;
    }

    private static function hasValidChecksum(string $digits): bool
    {
        if (str_starts_with($digits, self::LA_POSTE_SIREN)) {
            return 0 === array_sum(str_split($digits)) % 5;
        }

        $sum = 0;
        foreach (str_split(strrev($digits)) as $position => $digit) {
            $value = (int) $digit * (1 === $position % 2 ? 2 : 1);
            $sum += $value > 9 ? $value - 9 : $value;
        }

        return 0 === $sum % 10;
    }
}
