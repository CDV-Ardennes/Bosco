<?php
declare(strict_types=1);

namespace App\Application\Inventory;

use App\Domain\Model\Category;
use App\Domain\Model\ProcessingMode;
use App\Domain\Repository\CategoryRepository;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\CategoryId;

final readonly class UpdateCategory
{
    public function __construct(private CategoryRepository $categories)
    {
    }

    public function __invoke(
        AssociationId $associationId,
        CategoryId $id,
        string $name,
        ProcessingMode $processingMode,
        ?string $description,
    ): Category {
        $category = $this->categories->get($associationId, $id);
        $category->rename($name);
        $category->changeProcessingMode($processingMode);
        $category->describe($description);
        $this->categories->save($category);

        return $category;
    }
}
