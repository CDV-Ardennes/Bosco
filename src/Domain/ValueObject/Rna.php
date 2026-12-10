<?php
declare(strict_types=1);

namespace App\Domain\ValueObject;

use App\Domain\Exception\ValueObjectException;

/**
 * Number of the Répertoire National des Associations: "W", then the department code
 * (2A and 2B for Corsica), then 7 digits.
 */
final readonly class Rna
{
    public private(set) string $value;

    public function __construct(string $value)
    {
        $normalized = strtoupper(trim($value));

        if (!preg_match('/^W[0-9][0-9AB][0-9]{7}$/', $normalized)) {
            throw new ValueObjectException($value, 'Invalid RNA number');
        }

        $this->value = $normalized;
    }
}
