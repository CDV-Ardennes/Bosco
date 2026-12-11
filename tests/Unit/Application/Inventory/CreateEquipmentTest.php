<?php
declare(strict_types=1);

namespace App\Tests\Unit\Application\Inventory;

use App\Application\Inventory\CreateEquipment;
use App\Domain\Exception\CategoryException;
use App\Domain\Exception\EquipmentException;
use App\Domain\Model\Equipment;
use App\Domain\Model\EquipmentState;
use App\Domain\Model\ProcessingMode;
use App\Domain\Repository\CategoryRepository;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\CategoryId;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(CreateEquipment::class)]
final class CreateEquipmentTest extends EquipmentUseCaseTestCase
{
    public function testItCreatesAQuantityEquipmentInTheCategoryOfTheAssociation(): void
    {
        $category = self::category(ProcessingMode::Quantity);
        $categories = $this->createMock(CategoryRepository::class);
        $categories->expects($this->once())->method('get')->with($category->associationId, $category->id)->willReturn($category);
        $equipment = $this->createMock(EquipmentRepository::class);
        $equipment->expects($this->once())->method('save')->with(self::isInstanceOf(Equipment::class));

        $created = new CreateEquipment($categories, $equipment)($category->associationId, $category->id, self::details(), EquipmentState::Planned, 24, 'ignored');

        self::assertSame($category, $created->category);
        self::assertSame(24, $created->quantity);
        self::assertSame(EquipmentState::Planned, $created->state);
        self::assertNull($created->serialNumber);
    }

    public function testItCreatesAPooledEquipmentWithoutState(): void
    {
        $category = self::category(ProcessingMode::Pooled);
        $categories = self::createStub(CategoryRepository::class);
        $categories->method('get')->willReturn($category);

        $created = new CreateEquipment($categories, self::createStub(EquipmentRepository::class))($category->associationId, $category->id, self::details(), EquipmentState::InService, 24);

        self::assertNull($created->state);
        self::assertNull($created->quantity);
    }

    public function testItCreatesAnIndividualEquipmentWithItsSerialNumber(): void
    {
        $category = self::category(ProcessingMode::Individual);
        $categories = self::createStub(CategoryRepository::class);
        $categories->method('get')->willReturn($category);

        $created = new CreateEquipment($categories, self::createStub(EquipmentRepository::class))($category->associationId, $category->id, self::details(), EquipmentState::InService, null, 'AB-123-CD');

        self::assertSame('AB-123-CD', $created->serialNumber);
        self::assertSame(EquipmentState::InService, $created->state);
    }

    public function testAQuantityEquipmentNeedsAQuantity(): void
    {
        $category = self::category(ProcessingMode::Quantity);
        $categories = self::createStub(CategoryRepository::class);
        $categories->method('get')->willReturn($category);
        $equipment = $this->createMock(EquipmentRepository::class);
        $equipment->expects($this->never())->method('save');

        $this->expectExceptionObject(EquipmentException::invalidQuantity());

        new CreateEquipment($categories, $equipment)($category->associationId, $category->id, self::details(), EquipmentState::InService);
    }

    public function testItDoesNotCreateAnEquipmentInACategoryOfAnotherAssociation(): void
    {
        $associationId = AssociationId::create();
        $categoryId = CategoryId::create();
        $categories = self::createStub(CategoryRepository::class);
        $categories->method('get')->willThrowException(CategoryException::notFound($associationId, $categoryId));
        $equipment = $this->createMock(EquipmentRepository::class);
        $equipment->expects($this->never())->method('save');

        $this->expectException(CategoryException::class);

        new CreateEquipment($categories, $equipment)($associationId, $categoryId, self::details(), EquipmentState::InService, 1);
    }
}
