<?php
declare(strict_types=1);

namespace App\Domain\Repository;

use App\Domain\Exception\CategoryException;
use App\Domain\Model\Category;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\CategoryId;

interface CategoryRepository
{
    /**
     * @throws CategoryException when the category does not exist or belongs to another association
     */
    public function get(AssociationId $associationId, CategoryId $id): Category;

    /**
     * @return list<Category> sorted by name
     */
    public function listByAssociation(AssociationId $associationId): array;

    /**
     * Compares the trimmed names without regard to case.
     *
     * @param CategoryId|null $except a category to leave out, such as the category being renamed
     */
    public function nameExists(AssociationId $associationId, string $name, ?CategoryId $except = null): bool;

    public function save(Category $category): void;

    public function remove(Category $category): void;
}
