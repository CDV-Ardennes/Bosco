<?php
declare(strict_types=1);

namespace App\Domain\Valuation;

use App\Domain\Model\Category;

/**
 * The valuation of the counted equipment of one category, with its subtotals.
 */
final readonly class CategoryValuation
{
    /** In euro cents. */
    public int $totalPriceAtArrival;

    /** In euro cents. */
    public int $totalCurrentValue;

    /**
     * @param non-empty-list<EquipmentValuation> $rows
     */
    public function __construct(public Category $category, public array $rows)
    {
        $this->totalPriceAtArrival = array_sum(array_map(static fn (EquipmentValuation $row): int => $row->totalPriceAtArrival, $rows));
        $this->totalCurrentValue = array_sum(array_map(static fn (EquipmentValuation $row): int => $row->totalCurrentValue, $rows));
    }
}
