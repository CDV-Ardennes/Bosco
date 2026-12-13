<?php
declare(strict_types=1);

namespace App\Application\Inventory;

use App\Domain\Repository\CategoryRepository;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\CategoryId;

final readonly class DeleteCategory
{
    public function __construct(private CategoryRepository $categoryRepository)
    {
    }

    public function __invoke(AssociationId $associationId, CategoryId $id): void
    {
        $this->categoryRepository->remove($this->categoryRepository->get($associationId, $id));
    }
}
