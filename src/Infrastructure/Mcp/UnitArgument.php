<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp;

use App\Domain\Model\Equipment;
use App\Domain\Model\EquipmentUnit;
use App\Domain\Model\ProcessingMode;
use App\Domain\ValueObject\Id\EquipmentUnitId;

/**
 * Reads the unitId and unitLabel arguments of a tool: the unit of a pooled equipment, from its id or its label, or null
 * for the equipment itself.
 */
final class UnitArgument
{
    /**
     * @param bool $required whether a pooled equipment needs a unit
     *
     * @throws InvalidToolInput when a unit is given for an equipment that is not pooled, or is missing when required
     */
    public static function of(Equipment $equipment, ?string $unitId, ?string $unitLabel, bool $required = false): ?EquipmentUnit
    {
        $pooled = ProcessingMode::Pooled === $equipment->category->processingMode;
        if (null === $unitId && null === $unitLabel) {
            return $required && $pooled ? throw new InvalidToolInput('A pooled equipment needs the unitId or the unitLabel of the unit.') : null;
        }
        if (!$pooled) {
            throw new InvalidToolInput('Only a pooled equipment has units. Leave out unitId and unitLabel.');
        }

        return null !== $unitId ? $equipment->unit(new EquipmentUnitId($unitId)) : $equipment->unitByLabel((string) $unitLabel);
    }
}
