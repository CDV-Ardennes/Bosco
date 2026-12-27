<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\StorageLocation;

final readonly class LocationView
{
    public function __construct(
        public string $id,
        public string $name,
        /** the number of equipment that are in the location, or that have at least one unit there */
        public int $equipmentCount,
    ) {
    }
}
