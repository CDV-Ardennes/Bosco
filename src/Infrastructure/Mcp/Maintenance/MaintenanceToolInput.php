<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Maintenance;

use App\Domain\Model\Equipment;
use App\Domain\Model\EquipmentUnit;
use App\Domain\Model\ProcessingMode;
use App\Domain\ValueObject\Id\EquipmentUnitId;
use App\Infrastructure\Mcp\InvalidToolInput;

/**
 * Reads the arguments that the maintenance tools share: the date and the unit of the target.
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

    /**
     * The unit of a pooled equipment, from its id or its label, or null for the equipment itself.
     *
     * @throws InvalidToolInput when the equipment is not pooled and a unit is given
     */
    public static function unit(Equipment $equipment, ?string $unitId, ?string $unitLabel): ?EquipmentUnit
    {
        if (null === $unitId && null === $unitLabel) {
            return null;
        }
        if (ProcessingMode::Pooled !== $equipment->category->processingMode) {
            throw new InvalidToolInput('Only a pooled equipment has units. Leave out unitId and unitLabel.');
        }

        return null !== $unitId ? $equipment->unit(new EquipmentUnitId($unitId)) : $equipment->unitByLabel((string) $unitLabel);
    }
}
