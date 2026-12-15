<?php
declare(strict_types=1);

namespace App\Tests\Unit\Application\Inventory;

use App\Application\Inventory\AddCategoryAttributes;
use App\Domain\Exception\CategoryException;
use App\Domain\Model\AttributeType;
use App\Domain\Model\ProcessingMode;
use App\Domain\Repository\CategoryRepository;
use App\Domain\ValueObject\AttributeDefinition;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(AddCategoryAttributes::class)]
final class AddCategoryAttributesTest extends EquipmentUseCaseTestCase
{
    public function testItAddsTheAttributesAfterTheExistingOnes(): void
    {
        $category = self::category(ProcessingMode::Pooled);
        $category->defineAttributes([$colour = AttributeDefinition::create('Couleur', AttributeType::Text)]);
        $categoryRepository = $this->createMock(CategoryRepository::class);
        $categoryRepository->expects($this->once())->method('get')->with($category->association->id, $category->id)->willReturn($category);
        $categoryRepository->expects($this->once())->method('save')->with($category);

        new AddCategoryAttributes($categoryRepository)($category->association->id, $category->id, [
            $size = AttributeDefinition::create('Taille', AttributeType::Text),
            $length = AttributeDefinition::create('Longueur', AttributeType::Number),
        ]);

        self::assertSame([$colour, $size, $length], $category->attributes);
    }

    public function testItRefusesANameThatTheCategoryHas(): void
    {
        $category = self::category(ProcessingMode::Pooled);
        $category->defineAttributes([AttributeDefinition::create('Couleur', AttributeType::Text)]);
        $categoryRepository = $this->createMock(CategoryRepository::class);
        $categoryRepository->method('get')->willReturn($category);
        $categoryRepository->expects($this->never())->method('save');

        $this->expectExceptionObject(CategoryException::duplicateAttributeName('couleur'));

        new AddCategoryAttributes($categoryRepository)($category->association->id, $category->id, [AttributeDefinition::create('couleur', AttributeType::Text)]);
    }
}
