<?php
declare(strict_types=1);

namespace App\Tests\Unit\Application\Inventory;

use App\Application\Inventory\DeleteCategory;
use App\Domain\Exception\CategoryException;
use App\Domain\Model\Association;
use App\Domain\Model\Category;
use App\Domain\Model\ProcessingMode;
use App\Domain\Repository\CategoryRepository;
use App\Domain\Service\SlugGenerator;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Slug;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DeleteCategory::class)]
final class DeleteCategoryTest extends TestCase
{
    private Category $category;

    protected function setUp(): void
    {
        $slugGenerator = self::createStub(SlugGenerator::class);
        $slugGenerator->method('generate')->willReturn(new Slug('club-de-voile'));
        $this->category = new Category(Association::register('Club de voile', $slugGenerator), 'Bateaux', ProcessingMode::Individual);
    }

    public function testItDeletesTheCategory(): void
    {
        $categories = $this->createMock(CategoryRepository::class);
        $categories->expects($this->once())->method('get')->with($this->category->associationId, $this->category->id)->willReturn($this->category);
        $categories->expects($this->once())->method('remove')->with($this->category);

        new DeleteCategory($categories)($this->category->associationId, $this->category->id);
    }

    public function testItDoesNotRemoveACategoryThatIsNotFound(): void
    {
        $otherAssociationId = AssociationId::create();
        $categories = $this->createMock(CategoryRepository::class);
        $categories->method('get')->willThrowException(CategoryException::notFound($otherAssociationId, $this->category->id));
        $categories->expects($this->never())->method('remove');

        $this->expectException(CategoryException::class);

        new DeleteCategory($categories)($otherAssociationId, $this->category->id);
    }
}
