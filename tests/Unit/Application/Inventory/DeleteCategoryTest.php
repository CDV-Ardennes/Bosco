<?php
declare(strict_types=1);

namespace App\Tests\Unit\Application\Inventory;

use App\Application\Inventory\DeleteCategory;
use App\Domain\Exception\CategoryException;
use App\Domain\Model\Association;
use App\Domain\Model\Category;
use App\Domain\Model\ProcessingMode;
use App\Tests\Double\InMemoryCategoryRepository;
use App\Tests\Double\StubSlugGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DeleteCategory::class)]
final class DeleteCategoryTest extends TestCase
{
    private InMemoryCategoryRepository $categories;
    private DeleteCategory $deleteCategory;
    private Association $association;
    private Category $category;

    protected function setUp(): void
    {
        $this->categories = new InMemoryCategoryRepository();
        $this->deleteCategory = new DeleteCategory($this->categories);
        $this->association = Association::register('Club de voile', new StubSlugGenerator());
        $this->category = new Category($this->association, 'Bateaux', ProcessingMode::Individual);
        $this->categories->save($this->category);
    }

    public function testItDeletesTheCategory(): void
    {
        ($this->deleteCategory)($this->association->id, $this->category->id);

        self::assertSame([], $this->categories->listByAssociation($this->association->id));
    }

    public function testItCannotDeleteACategoryOfAnotherAssociation(): void
    {
        $other = Association::register('Club de tennis', new StubSlugGenerator());

        try {
            ($this->deleteCategory)($other->id, $this->category->id);
            self::fail('CategoryException was not thrown');
        } catch (CategoryException) {
            self::assertSame([$this->category], $this->categories->listByAssociation($this->association->id));
        }
    }
}
