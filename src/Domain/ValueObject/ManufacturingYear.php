<?php
declare(strict_types=1);

namespace App\Domain\ValueObject;

use App\Domain\Exception\ValueObjectException;
use Symfony\Component\Clock\Clock;

/**
 * The year when a piece of equipment was made: four digits, not after the current year.
 */
final readonly class ManufacturingYear
{
    public private(set) string $value;

    public function __construct(string $value)
    {
        $normalized = trim($value);

        if (!preg_match('/^[0-9]{4}$/', $normalized) || (int) $normalized > (int) Clock::get()->now()->format('Y')) {
            throw new ValueObjectException($value, 'Invalid manufacturing year');
        }

        $this->value = $normalized;
    }
}
