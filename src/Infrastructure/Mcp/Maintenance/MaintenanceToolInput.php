<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Maintenance;

use App\Infrastructure\Mcp\InvalidToolInput;

/**
 * Reads the date argument of the maintenance tools.
 */
final readonly class MaintenanceToolInput
{
    /**
     * @throws InvalidToolInput when the date is not in the Y-m-d format
     */
    public static function date(string $date): \DateTimeImmutable
    {
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if (false === $parsed || $parsed->format('Y-m-d') !== $date) {
            throw new InvalidToolInput(\sprintf('The date "%s" is not a valid Y-m-d date.', $date));
        }

        return $parsed;
    }
}
