<?php
declare(strict_types=1);

namespace App\Tests\Unit\Application\Inventory;

use App\Application\Inventory\DeleteCategory;
use App\Domain\Exception\CategoryException;
use App\Domain\Model\Association;
use App\Domain\Model\Category;
use App\Domain\Model\Equipment;
use App\Domain\Model\EquipmentState;
use App\Domain\Model\ProcessingMode;
use App\Domain\Repository\CategoryRepository;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\Service\PhotoStorage;
use App\Domain\Service\SlugGenerator;
use App\Domain\ValueObject\EquipmentDetails;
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

    public function testItDeletesTheCategoryAndThePhotosOfTheInventoriesOfItsEquipment(): void
    {
        $associationId = $this->category->association->id;
        $equipment = [
            Equipment::individual($this->category, new EquipmentDetails('Laser', new \DateTimeImmutable('2024-03-15')), null, EquipmentState::InService),
            Equipment::individual($this->category, new EquipmentDetails('Optimist', new \DateTimeImmutable('2024-03-15')), null, EquipmentState::InService),
        ];
        $categoryRepository = $this->createMock(CategoryRepository::class);
        $categoryRepository->expects($this->once())->method('get')->with($associationId, $this->category->id)->willReturn($this->category);
        $categoryRepository->expects($this->once())->method('remove')->with($this->category);
        $equipmentRepository = $this->createMock(EquipmentRepository::class);
        $equipmentRepository->expects($this->once())->method('listByAssociation')->with($associationId, $this->category->id)->willReturn($equipment);
        $photoStorage = $this->createMock(PhotoStorage::class);
        $deleted = [];
        $photoStorage->expects($this->exactly(2))->method('deleteDirectory')->willReturnCallback(static function (string $path) use (&$deleted): void {
            $deleted[] = $path;
        });

        new DeleteCategory($categoryRepository, $equipmentRepository, $photoStorage)($associationId, $this->category->id);

        self::assertSame([$associationId.'/'.$equipment[0]->id, $associationId.'/'.$equipment[1]->id], $deleted);
    }

    public function testItDoesNotRemoveACategoryThatIsNotFound(): void
    {
        $otherAssociationId = AssociationId::create();
        $categoryRepository = $this->createMock(CategoryRepository::class);
        $categoryRepository->method('get')->willThrowException(CategoryException::notFound($otherAssociationId, $this->category->id));
        $categoryRepository->expects($this->never())->method('remove');
        $photoStorage = $this->createMock(PhotoStorage::class);
        $photoStorage->expects($this->never())->method('deleteDirectory');

        $this->expectException(CategoryException::class);

        new DeleteCategory($categoryRepository, self::createStub(EquipmentRepository::class), $photoStorage)($otherAssociationId, $this->category->id);
    }
}
