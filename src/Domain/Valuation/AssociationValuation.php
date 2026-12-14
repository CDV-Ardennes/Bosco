<?php
declare(strict_types=1);

namespace App\Domain\Valuation;

use App\Domain\Model\Equipment;

/**
 * The value of the equipment of an association, grouped by category (ADR 0012). A category with no counted equipment
 * is left out.
 */
final readonly class AssociationValuation
{
    /** In euro cents. */
    public int $totalPriceAtArrival;

    /** In euro cents. */
    public int $totalCurrentValue;

    /** The number of equipment with a counted item that has no price: the totals are incomplete. */
    public int $incompleteCount;

    /**
     * @param list<CategoryValuation> $categories
     */
    private function __construct(public array $categories)
    {
        $this->totalPriceAtArrival = array_sum(array_map(static fn (CategoryValuation $category): int => $category->totalPriceAtArrival, $categories));
        $this->totalCurrentValue = array_sum(array_map(static fn (CategoryValuation $category): int => $category->totalCurrentValue, $categories));

        $incompleteCount = 0;
        foreach ($categories as $category) {
            foreach ($category->rows as $row) {
                $incompleteCount += $row->complete ? 0 : 1;
            }
        }
        $this->incompleteCount = $incompleteCount;
    }

    /**
     * @param list<Equipment> $equipment grouped by category: the categories and the rows keep this order
     */
    public static function of(array $equipment): self
    {
        $categories = [];
        $rows = [];
        foreach ($equipment as $item) {
            $row = EquipmentValuation::of($item);
            if (null === $row) {
                continue;
            }
            $key = (string) $item->category->id;
            $categories[$key] ??= $item->category;
            $rows[$key][] = $row;
        }

        $valuations = [];
        foreach ($categories as $key => $category) {
            $valuations[] = new CategoryValuation($category, $rows[$key]);
        }

        return new self($valuations);
    }
}
