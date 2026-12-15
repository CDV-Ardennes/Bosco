<?php
declare(strict_types=1);

namespace App\Domain\Maintenance;

use App\Domain\Model\Maintenance;

/**
 * The total cost of the maintenances of an item, per year of the maintenance date (ADR 0026).
 */
final readonly class MaintenanceCosts
{
    /**
     * @param list<Maintenance> $maintenances
     *
     * @return array<int, int> the total in euro cents, by year, the latest year first
     */
    public static function perYear(array $maintenances): array
    {
        $costs = [];
        foreach ($maintenances as $maintenance) {
            $year = (int) $maintenance->date->format('Y');
            $costs[$year] = ($costs[$year] ?? 0) + $maintenance->totalCost();
        }
        krsort($costs);

        return $costs;
    }
}
