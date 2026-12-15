<?php
declare(strict_types=1);

namespace App\Domain\InventoryBook;

use App\Domain\Model\Category;
use App\Domain\Valuation\CategoryValuation;

/**
 * One category of the inventory book, with its equipment sorted by name.
 */
final readonly class CategorySection
{
    /**
     * @param CategoryValuation|null         $valuation null when no equipment of the category counts in the totals
     * @param non-empty-list<EquipmentEntry> $entries
     */
    public function __construct(
        public Category $category,
        public ?CategoryValuation $valuation,
        public array $entries,
    ) {
    }
}
