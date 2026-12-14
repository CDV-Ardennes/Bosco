<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Equipment;

use App\Domain\Model\EquipmentUnit;

final readonly class UnitView
{
    public function __construct(
        public string $id,
        /** the mark on the item, such as "M4" */
        public string $label,
        public string $state,
    ) {
    }

    public static function fromUnit(EquipmentUnit $unit): self
    {
        return new self((string) $unit->id, $unit->label, $unit->state->value);
    }
}
