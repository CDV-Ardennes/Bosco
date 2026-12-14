<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Equipment;

final readonly class ImportRowError
{
    public function __construct(
        /** the index of the row, from 0 */
        public int $row,
        public string $message,
    ) {
    }
}
