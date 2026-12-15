<?php
declare(strict_types=1);

namespace App\Application\Inventory;

/**
 * An attribute value of an import that doesn't match the type of its attribute. The import writes it in the notes of the
 * equipment or of the unit, as a line « Nom : valeur » (ADR 0027).
 */
final readonly class ImportedValueInNotes
{
    /**
     * @param string      $attribute the name of the attribute, as the category writes it
     * @param string      $value     the value as the row gives it
     * @param string|null $unitLabel the unit whose notes have the value, null for the equipment
     */
    public function __construct(
        public string $attribute,
        public string $value,
        public ?string $unitLabel = null,
    ) {
    }
}
