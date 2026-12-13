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
        $categoryRepository = $this->createMock(CategoryRepository::class);
        $categoryRepository->expects($this->once())->method('get')->with($this->category->association->id, $this->category->id)->willReturn($this->category);
        $categoryRepository->expects($this->once())->method('remove')->with($this->category);

        new DeleteCategory($categoryRepository)($this->category->association->id, $this->category->id);
    }

    public function testItDoesNotRemoveACategoryThatIsNotFound(): void
    {
        $otherAssociationId = AssociationId::create();
        $categoryRepository = $this->createMock(CategoryRepository::class);
        $categoryRepository->method('get')->willThrowException(CategoryException::notFound($otherAssociationId, $this->category->id));
        $categoryRepository->expects($this->never())->method('remove');

        $this->expectException(CategoryException::class);

        new DeleteCategory($categoryRepository)($otherAssociationId, $this->category->id);
    }
}
