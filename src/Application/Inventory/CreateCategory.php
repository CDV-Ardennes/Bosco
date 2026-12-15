<?php
declare(strict_types=1);

namespace App\Application\Inventory;

use App\Domain\Exception\CategoryException;
use App\Domain\Model\Category;
use App\Domain\Model\ProcessingMode;
use App\Domain\Repository\AssociationRepository;
use App\Domain\Repository\CategoryRepository;
use App\Domain\ValueObject\AttributeDefinition;
use App\Domain\ValueObject\Id\AssociationId;

final readonly class CreateCategory
{
    public function __construct(
        private AssociationRepository $associationRepository,
        private CategoryRepository $categoryRepository,
    ) {
    }

    /**
     * @param list<AttributeDefinition> $attributes
     *
     * @throws CategoryException when two attributes have the same name
     */
    public function __invoke(
        AssociationId $associationId,
        string $name,
        ProcessingMode $processingMode,
        ?string $description = null,
        array $attributes = [],
    ): Category {
        $category = new Category($this->associationRepository->get($associationId), $name, $processingMode, $description);
        $category->defineAttributes($attributes);
        $this->categoryRepository->save($category);

        return $category;
    }
}
