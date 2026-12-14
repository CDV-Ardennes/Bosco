<?php
declare(strict_types=1);

namespace App\Domain\Valuation;

use App\Domain\Model\Equipment;
use App\Domain\Model\EquipmentState;
use App\Domain\Model\EquipmentUnit;
use App\Domain\Model\ProcessingMode;

/**
 * The value of the counted items of one equipment, for the valuation screen (ADR 0012). An item counts in every
 * state except planned and decommissioned. An item with no price is counted in the quantity and adds nothing to the
 * totals: the valuation is then incomplete.
 */
final readonly class EquipmentValuation
{
    /**
     * @param int  $totalPriceAtArrival in euro cents
     * @param int  $totalCurrentValue   in euro cents
     * @param bool $complete            false when a counted item has no price
     */
    private function __construct(
        public Equipment $equipment,
        public int $quantity,
        public int $totalPriceAtArrival,
        public int $totalCurrentValue,
        public bool $complete,
    ) {
    }

    /**
     * Null when no item of the equipment counts.
     */
    public static function of(Equipment $equipment): ?self
    {
        return match ($equipment->category->processingMode) {
            ProcessingMode::Individual => self::ofItems($equipment, 1),
            ProcessingMode::Quantity => self::ofItems($equipment, $equipment->quantity ?? 0),
            ProcessingMode::Pooled => self::ofUnits($equipment),
        };
    }

    public static function counts(EquipmentState $state): bool
    {
        return EquipmentState::Planned !== $state && EquipmentState::Decommissioned !== $state;
    }

    private static function ofItems(Equipment $equipment, int $quantity): ?self
    {
        if (null === $equipment->state || !self::counts($equipment->state) || $quantity < 1) {
            return null;
        }

        return new self(
            $equipment,
            $quantity,
            ($equipment->priceAtArrival ?? 0) * $quantity,
            ($equipment->currentValue() ?? 0) * $quantity,
            null !== $equipment->priceAtArrival,
        );
    }

    private static function ofUnits(Equipment $equipment): ?self
    {
        $units = array_filter($equipment->units(), static fn (EquipmentUnit $unit): bool => self::counts($unit->state));
        if ([] === $units) {
            return null;
        }

        $totalPriceAtArrival = $totalCurrentValue = 0;
        $complete = true;
        foreach ($units as $unit) {
            $price = $unit->effectivePriceAtArrival();
            if (null === $price) {
                $complete = false;
                continue;
            }
            $totalPriceAtArrival += $price;
            $totalCurrentValue += $equipment->valueOf($price);
        }

        return new self($equipment, \count($units), $totalPriceAtArrival, $totalCurrentValue, $complete);
    }
}
