<?php
declare(strict_types=1);

namespace App\Application\Inventory;

use App\Domain\Exception\CategoryException;
use App\Domain\Model\Category;
use App\Domain\Repository\CategoryRepository;
use App\Domain\ValueObject\AttributeDefinition;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\CategoryId;

/**
 * Adds attributes at the end of the list of a category, for the MCP tool add_category_attributes (ADR 0027). A new
 * attribute removes and converts no value, so the equipment of the category doesn't change.
 */
final readonly class AddCategoryAttributes
{
    public function __construct(private CategoryRepository $categoryRepository)
    {
    }

    /**
     * @param list<AttributeDefinition> $attributes
     *
     * @throws CategoryException when the category is not found, or two attributes have the same name
     */
    public function __invoke(AssociationId $associationId, CategoryId $id, array $attributes): Category
    {
        $category = $this->categoryRepository->get($associationId, $id);
        $category->defineAttributes([...$category->attributes, ...$attributes]);
        $this->categoryRepository->save($category);

        return $category;
    }
}
