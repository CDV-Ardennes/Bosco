<?php
declare(strict_types=1);

namespace App\Application\Inventory;

use App\Domain\Model\Equipment;
use App\Domain\Model\StorageLocation;

final readonly class ImportEquipmentResult
{
    /**
     * @param list<Equipment>                        $equipment        one per valid row, in the order of the rows
     * @param array<int, string>                     $errors           the error of each invalid row, by index of the row (from 0)
     * @param bool                                   $saved            false when a row has an error
     * @param array<int, list<ImportedValueInNotes>> $valuesInNotes    the attribute values written in the notes, by index of the row
     * @param list<StorageLocation>                  $createdLocations the locations that the association didn't have, empty when nothing is saved
     */
    public function __construct(
        public array $equipment,
        public array $errors,
        public bool $saved,
        public array $valuesInNotes = [],
        public array $createdLocations = [],
    ) {
    }
}
