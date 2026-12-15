<?php
declare(strict_types=1);

namespace App\Tests\Unit\Application\Inventory;

use App\Application\Inventory\SetAttributeValues;
use App\Domain\Exception\ValueObjectException;
use App\Domain\Model\AttributeType;
use App\Domain\Model\Equipment;
use App\Domain\Model\EquipmentState;
use App\Domain\Model\ProcessingMode;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\ValueObject\AttributeDefinition;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(SetAttributeValues::class)]
final class SetAttributeValuesTest extends EquipmentUseCaseTestCase
{
    public function testItSetsTheValuesOfTheEquipmentAndKeepsTheOthers(): void
    {
        [$item, $sail, $size] = self::lasers();
        $item->changeAttributeValues([(string) $size->id => 4]);
        $equipmentRepository = $this->createMock(EquipmentRepository::class);
        $equipmentRepository->expects($this->once())->method('get')->with($item->association->id, $item->id)->willReturn($item);
        $equipmentRepository->expects($this->once())->method('save')->with($item);

        new SetAttributeValues($equipmentRepository)($item->association->id, $item->id, null, [(string) $sail->id => 'Radial']);

        self::assertSame('Radial', $item->attributeValues->get((string) $sail->id));
        self::assertSame(4, $item->attributeValues->get((string) $size->id));
    }

    public function testItSetsTheValuesOfAUnit(): void
    {
        [$item, $sail] = self::lasers();
        $unit = $item->addUnit('207653', EquipmentState::InService);
        $equipmentRepository = $this->createMock(EquipmentRepository::class);
        $equipmentRepository->method('get')->willReturn($item);
        $equipmentRepository->expects($this->once())->method('save')->with($item);

        new SetAttributeValues($equipmentRepository)($item->association->id, $item->id, $unit->id, [(string) $sail->id => 'Standard']);

        self::assertSame('Standard', $unit->attributeValues->get((string) $sail->id));
        self::assertTrue($item->attributeValues->isEmpty());
    }

    public function testItDoesNotSaveAValueOfTheWrongType(): void
    {
        [$item, , $size] = self::lasers();
        $equipmentRepository = $this->createMock(EquipmentRepository::class);
        $equipmentRepository->method('get')->willReturn($item);
        $equipmentRepository->expects($this->never())->method('save');

        $this->expectException(ValueObjectException::class);

        new SetAttributeValues($equipmentRepository)($item->association->id, $item->id, null, [(string) $size->id => 'grand']);
    }

    /**
     * @return array{Equipment, AttributeDefinition, AttributeDefinition}
     */
    private static function lasers(): array
    {
        $category = self::category(ProcessingMode::Pooled);
        $sail = AttributeDefinition::create('Taille de voile', AttributeType::Text);
        $size = AttributeDefinition::create('Nombre de lattes', AttributeType::Number);
        $category->defineAttributes([$sail, $size]);

        return [Equipment::pooled($category, self::details('Lasers')), $sail, $size];
    }
}
