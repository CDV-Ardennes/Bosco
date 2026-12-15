<?php
declare(strict_types=1);

namespace App\Tests\Unit\Application\Inventory;

use App\Application\Inventory\UpdateCategory;
use App\Domain\Exception\AttributeValuesDropped;
use App\Domain\Exception\CategoryException;
use App\Domain\Model\Association;
use App\Domain\Model\AttributeType;
use App\Domain\Model\Category;
use App\Domain\Model\Equipment;
use App\Domain\Model\EquipmentState;
use App\Domain\Model\ProcessingMode;
use App\Domain\Repository\CategoryRepository;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\Service\SlugGenerator;
use App\Domain\Service\TransactionRunner;
use App\Domain\ValueObject\AttributeDefinition;
use App\Domain\ValueObject\EquipmentDetails;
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

        $updated = new UpdateCategory($categoryRepository, $equipmentRepository, self::transactionRunner())($category->association->id, $category->id, 'Gilets', ProcessingMode::Pooled, null);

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

        new UpdateCategory($categoryRepository, self::createStub(EquipmentRepository::class), self::transactionRunner())($otherAssociationId, $category->id, 'Balles', ProcessingMode::Quantity, null);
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

        new UpdateCategory($categoryRepository, $equipmentRepository, self::transactionRunner())($category->association->id, $category->id, 'Gilets', ProcessingMode::Pooled, null);
    }

    public function testItUpdatesACategoryThatHasEquipmentWhenTheProcessingModeDoesNotChange(): void
    {
        $category = new Category(self::association(), 'Gilets', ProcessingMode::Quantity);
        $categoryRepository = $this->createMock(CategoryRepository::class);
        $categoryRepository->method('get')->willReturn($category);
        $categoryRepository->expects($this->once())->method('save')->with($category);
        $equipmentRepository = $this->createMock(EquipmentRepository::class);
        $equipmentRepository->expects($this->never())->method('existsInCategory');

        new UpdateCategory($categoryRepository, $equipmentRepository, self::transactionRunner())($category->association->id, $category->id, 'Gilets de sauvetage', ProcessingMode::Quantity, null);

        self::assertSame('Gilets de sauvetage', $category->name);
    }

    public function testItKeepsTheValuesWhenAnAttributeIsRenamedOrMoved(): void
    {
        [$category, $brand, $power] = self::motorBoats();
        $equipment = self::boat($category, [(string) $brand->id => 'Mercury', (string) $power->id => 25]);
        $equipmentRepository = $this->createMock(EquipmentRepository::class);
        $equipmentRepository->expects($this->never())->method('listByAssociation');

        self::update($category, $equipmentRepository, [
            new AttributeDefinition($power->id, 'Puissance', AttributeType::Number),
            new AttributeDefinition($brand->id, 'Marque du moteur', AttributeType::Text),
        ]);

        self::assertSame(['Puissance', 'Marque du moteur'], array_map(static fn (AttributeDefinition $attribute): string => $attribute->name, $category->attributes));
        self::assertSame('Mercury', $equipment->attributeValues->get((string) $brand->id));
    }

    public function testItAsksToConfirmTheValuesThatAChangeDrops(): void
    {
        [$category, $brand, $power] = self::motorBoats();
        $equipment = self::boat($category, [(string) $brand->id => 'Mercury', (string) $power->id => 25]);
        $categoryRepository = $this->createMock(CategoryRepository::class);
        $categoryRepository->method('get')->willReturn($category);
        $categoryRepository->expects($this->never())->method('save');
        $equipmentRepository = $this->createMock(EquipmentRepository::class);
        $equipmentRepository->expects($this->once())->method('listByAssociation')->with($category->association->id, $category->id)->willReturn([$equipment]);
        $equipmentRepository->expects($this->never())->method('save');

        try {
            new UpdateCategory($categoryRepository, $equipmentRepository, self::transactionRunner())(
                $category->association->id,
                $category->id,
                $category->name,
                $category->processingMode,
                null,
                [new AttributeDefinition($brand->id, 'Marque', AttributeType::Number)],
            );
            self::fail('The update must ask for a confirmation.');
        } catch (AttributeValuesDropped $e) {
            self::assertSame(2, $e->count);
        }

        self::assertCount(2, $category->attributes);
        self::assertSame('Mercury', $equipment->attributeValues->get((string) $brand->id));
    }

    public function testItAppliesTheChangeToTheEquipmentOfTheCategoryOnceConfirmed(): void
    {
        [$category, $brand, $power] = self::motorBoats();
        $equipment = self::boat($category, [(string) $brand->id => 'Mercury', (string) $power->id => 25]);
        $equipmentRepository = $this->createMock(EquipmentRepository::class);
        $equipmentRepository->method('listByAssociation')->willReturn([$equipment]);
        $equipmentRepository->expects($this->exactly(2))->method('save')->with($equipment);

        self::update($category, $equipmentRepository, [
            new AttributeDefinition($brand->id, 'Marque', AttributeType::Text),
            new AttributeDefinition($power->id, 'Puissance', AttributeType::Text),
        ], confirmedDrops: 0);

        self::assertSame('Mercury', $equipment->attributeValues->get((string) $brand->id));
        self::assertSame('25', $equipment->attributeValues->get((string) $power->id));

        self::update($category, $equipmentRepository, [new AttributeDefinition($power->id, 'Puissance', AttributeType::Text)], confirmedDrops: 1);

        self::assertNull($equipment->attributeValues->get((string) $brand->id));
        self::assertCount(1, $category->attributes);
    }

    /**
     * @param list<AttributeDefinition> $attributes
     */
    private static function update(Category $category, EquipmentRepository $equipmentRepository, array $attributes, int $confirmedDrops = 0): void
    {
        $categoryRepository = self::createStub(CategoryRepository::class);
        $categoryRepository->method('get')->willReturn($category);

        new UpdateCategory($categoryRepository, $equipmentRepository, self::transactionRunner())(
            $category->association->id,
            $category->id,
            $category->name,
            $category->processingMode,
            null,
            $attributes,
            $confirmedDrops,
        );
    }

    /**
     * @return array{Category, AttributeDefinition, AttributeDefinition}
     */
    private static function motorBoats(): array
    {
        $category = new Category(self::association(), 'Bateaux moteur', ProcessingMode::Individual);
        $brand = AttributeDefinition::create('Marque', AttributeType::Text);
        $power = AttributeDefinition::create('Puissance', AttributeType::Number);
        $category->defineAttributes([$brand, $power]);

        return [$category, $brand, $power];
    }

    /**
     * @param array<string, mixed> $values
     */
    private static function boat(Category $category, array $values): Equipment
    {
        $equipment = Equipment::individual($category, new EquipmentDetails('Newmatic', new \DateTimeImmutable('2024-01-01')), null, EquipmentState::InService);
        $equipment->changeAttributeValues($values);

        return $equipment;
    }

    private static function transactionRunner(): TransactionRunner
    {
        return new class implements TransactionRunner {
            public function run(callable $operation): mixed
            {
                return $operation();
            }
        };
    }

    private static function association(): Association
    {
        $slugGenerator = self::createStub(SlugGenerator::class);
        $slugGenerator->method('generate')->willReturn(new Slug('club-de-voile'));

        return Association::register('Club de voile', $slugGenerator);
    }
}
