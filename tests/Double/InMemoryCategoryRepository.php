<?php
declare(strict_types=1);

namespace App\Tests\Double;

use App\Domain\Exception\CategoryException;
use App\Domain\Model\Category;
use App\Domain\Repository\CategoryRepository;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\CategoryId;

final class InMemoryCategoryRepository implements CategoryRepository
{
    /** @var array<string, Category> */
    private array $categories = [];

    public int $saves = 0;

    public function get(AssociationId $associationId, CategoryId $id): Category
    {
        $category = $this->categories[(string) $id] ?? null;

        if (null === $category || (string) $category->associationId !== (string) $associationId) {
            throw CategoryException::notFound($associationId, $id);
        }

        return $category;
    }

    public function listByAssociation(AssociationId $associationId): array
    {
        $categories = array_values(array_filter(
            $this->categories,
            static fn (Category $category): bool => (string) $category->associationId === (string) $associationId,
        ));
        usort($categories, static fn (Category $a, Category $b): int => $a->name <=> $b->name);

        return $categories;
    }

    public function nameExists(AssociationId $associationId, string $name, ?CategoryId $except = null): bool
    {
        $name = mb_strtolower(trim($name));

        return array_any(
            $this->listByAssociation($associationId),
            static fn (Category $category): bool => mb_strtolower($category->name) === $name
                && (string) $category->id !== (string) $except,
        );
    }

    public function save(Category $category): void
    {
        $this->categories[(string) $category->id] = $category;
        ++$this->saves;
    }

    public function remove(Category $category): void
    {
        unset($this->categories[(string) $category->id]);
    }
}
