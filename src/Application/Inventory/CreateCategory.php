<?php
declare(strict_types=1);

namespace App\Application\Inventory;

use App\Domain\Model\Category;
use App\Domain\Model\ProcessingMode;
use App\Domain\Repository\AssociationRepository;
use App\Domain\Repository\CategoryRepository;
use App\Domain\ValueObject\Id\AssociationId;

final readonly class CreateCategory
{
    public function __construct(
        private AssociationRepository $associations,
        private CategoryRepository $categories,
    ) {
    }

    public function __invoke(
        AssociationId $associationId,
        string $name,
        ProcessingMode $processingMode,
        ?string $description = null,
    ): Category {
        $category = new Category($this->associations->get($associationId), $name, $processingMode, $description);
        $this->categories->save($category);

        return $category;
    }
}
