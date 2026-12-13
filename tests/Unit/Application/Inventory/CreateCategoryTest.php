<?php
declare(strict_types=1);

namespace App\Tests\Unit\Application\Inventory;

use App\Application\Inventory\CreateCategory;
use App\Domain\Exception\AssociationException;
use App\Domain\Model\Association;
use App\Domain\Model\Category;
use App\Domain\Model\ProcessingMode;
use App\Domain\Repository\AssociationRepository;
use App\Domain\Repository\CategoryRepository;
use App\Domain\Service\SlugGenerator;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Slug;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(CreateCategory::class)]
final class CreateCategoryTest extends TestCase
{
    public function testItCreatesACategoryInTheAssociation(): void
    {
        $association = self::association();
        $associationRepository = $this->createMock(AssociationRepository::class);
        $associationRepository->expects($this->once())->method('get')->with($association->id)->willReturn($association);
        $categoryRepository = $this->createMock(CategoryRepository::class);
        $categoryRepository->expects($this->once())->method('save')->with(self::isInstanceOf(Category::class));

        $category = new CreateCategory($associationRepository, $categoryRepository)($association->id, 'Bateaux', ProcessingMode::Individual, 'Dériveurs');

        self::assertSame($association, $category->association);
        self::assertSame('Bateaux', $category->name);
        self::assertSame(ProcessingMode::Individual, $category->processingMode);
        self::assertSame('Dériveurs', $category->description);
    }

    public function testItRejectsAnUnknownAssociation(): void
    {
        $id = AssociationId::create();
        $associationRepository = self::createStub(AssociationRepository::class);
        $associationRepository->method('get')->willThrowException(AssociationException::notFound($id));
        $categoryRepository = $this->createMock(CategoryRepository::class);
        $categoryRepository->expects($this->never())->method('save');

        $this->expectException(AssociationException::class);

        new CreateCategory($associationRepository, $categoryRepository)($id, 'Bateaux', ProcessingMode::Individual);
    }

    private static function association(): Association
    {
        $slugGenerator = self::createStub(SlugGenerator::class);
        $slugGenerator->method('generate')->willReturn(new Slug('club-de-voile'));

        return Association::register('Club de voile', $slugGenerator);
    }
}
