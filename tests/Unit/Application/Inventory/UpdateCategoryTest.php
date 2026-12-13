<?php
declare(strict_types=1);

namespace App\Tests\Unit\Application\Inventory;

use App\Application\Inventory\UpdateCategory;
use App\Domain\Exception\CategoryException;
use App\Domain\Model\Association;
use App\Domain\Model\Category;
use App\Domain\Model\ProcessingMode;
use App\Domain\Repository\CategoryRepository;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\Service\SlugGenerator;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Slug;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

#[CoversClass(UpdateCategory::class)]
final class UpdateCategoryTest extends TestCase
{
    use ClockSensitiveTrait;

    public function testItUpdatesTheCategory(): void
    {
        $clock = self::mockTime('2026-12-10 10:00:00');
        $category = new Category(self::association(), 'Bateaux', ProcessingMode::Individual, 'Dériveurs');
        $clock->sleep(3600);
        $categoryRepository = $this->createMock(CategoryRepository::class);
        $categoryRepository->expects($this->once())->method('get')->with($category->association->id, $category->id)->willReturn($category);
        $categoryRepository->expects($this->once())->method('save')->with($category);

        $equipmentRepository = self::createStub(EquipmentRepository::class);
        $equipmentRepository->method('existsInCategory')->willReturn(false);

        $updated = new UpdateCategory($categoryRepository, $equipmentRepository)($category->association->id, $category->id, 'Gilets', ProcessingMode::Pooled, null);

        self::assertSame($category, $updated);
        self::assertSame('Gilets', $category->name);
        self::assertSame(ProcessingMode::Pooled, $category->processingMode);
        self::assertNull($category->description);
        self::assertEquals(new \DateTimeImmutable('2026-12-10 11:00:00'), $category->updatedAt);
    }

    public function testItDoesNotSaveACategoryThatIsNotFound(): void
    {
        $category = new Category(self::association(), 'Bateaux', ProcessingMode::Individual);
        $otherAssociationId = AssociationId::create();
        $categoryRepository = $this->createMock(CategoryRepository::class);
        $categoryRepository->method('get')->willThrowException(CategoryException::notFound($otherAssociationId, $category->id));
        $categoryRepository->expects($this->never())->method('save');

        $this->expectException(CategoryException::class);

        new UpdateCategory($categoryRepository, self::createStub(EquipmentRepository::class))($otherAssociationId, $category->id, 'Balles', ProcessingMode::Quantity, null);
    }

    public function testItRefusesToChangeTheProcessingModeOfACategoryThatHasEquipment(): void
    {
        $category = new Category(self::association(), 'Gilets', ProcessingMode::Quantity);
        $categoryRepository = $this->createMock(CategoryRepository::class);
        $categoryRepository->method('get')->willReturn($category);
        $categoryRepository->expects($this->never())->method('save');
        $equipmentRepository = $this->createMock(EquipmentRepository::class);
        $equipmentRepository->expects($this->once())->method('existsInCategory')->with($category->association->id, $category->id)->willReturn(true);

        $this->expectExceptionObject(CategoryException::processingModeLocked());

        new UpdateCategory($categoryRepository, $equipmentRepository)($category->association->id, $category->id, 'Gilets', ProcessingMode::Pooled, null);
    }

    public function testItUpdatesACategoryThatHasEquipmentWhenTheProcessingModeDoesNotChange(): void
    {
        $category = new Category(self::association(), 'Gilets', ProcessingMode::Quantity);
        $categoryRepository = $this->createMock(CategoryRepository::class);
        $categoryRepository->method('get')->willReturn($category);
        $categoryRepository->expects($this->once())->method('save')->with($category);
        $equipmentRepository = $this->createMock(EquipmentRepository::class);
        $equipmentRepository->expects($this->never())->method('existsInCategory');

        new UpdateCategory($categoryRepository, $equipmentRepository)($category->association->id, $category->id, 'Gilets de sauvetage', ProcessingMode::Quantity, null);

        self::assertSame('Gilets de sauvetage', $category->name);
    }

    private static function association(): Association
    {
        $slugGenerator = self::createStub(SlugGenerator::class);
        $slugGenerator->method('generate')->willReturn(new Slug('club-de-voile'));

        return Association::register('Club de voile', $slugGenerator);
    }
}
