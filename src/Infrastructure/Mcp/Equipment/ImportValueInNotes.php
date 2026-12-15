<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Equipment;

final readonly class ImportValueInNotes
{
    public function __construct(
        /** the index of the row, from 0 */
        public int $row,
        /** the unit whose notes have the value, null for the equipment */
        public ?string $unitLabel,
        /** the name of the attribute */
        public string $name,
        public string $value,
    ) {
    }
}
