<?php
declare(strict_types=1);

namespace App\Tests\Unit\Application\Inventory;

use App\Application\Inventory\AddEquipmentUnit;
use App\Domain\Exception\EquipmentException;
use App\Domain\Model\Equipment;
use App\Domain\Model\EquipmentState;
use App\Domain\Model\ProcessingMode;
use App\Domain\Repository\EquipmentRepository;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(AddEquipmentUnit::class)]
final class AddEquipmentUnitTest extends EquipmentUseCaseTestCase
{
    public function testItAddsAUnitAndSaves(): void
    {
        $item = Equipment::pooled(self::category(ProcessingMode::Pooled), self::details());
        $equipmentRepository = $this->createMock(EquipmentRepository::class);
        $equipmentRepository->expects($this->once())->method('get')->with($item->association->id, $item->id)->willReturn($item);
        $equipmentRepository->expects($this->once())->method('save')->with($item);

        $unit = new AddEquipmentUnit($equipmentRepository)($item->association->id, $item->id, 'M1', EquipmentState::Planned);

        self::assertSame([$unit], $item->units());
        self::assertSame(EquipmentState::Planned, $unit->state);
        self::assertMatchesRegularExpression('/^[0-9A-HJKMNP-TV-Z]{6}$/', $unit->shortCode->value);
    }

    public function testItDoesNotSaveADuplicateUnit(): void
    {
        $item = Equipment::pooled(self::category(ProcessingMode::Pooled), self::details());
        $item->addUnit('M1', EquipmentState::InService);
        $equipmentRepository = $this->createMock(EquipmentRepository::class);
        $equipmentRepository->method('get')->willReturn($item);
        $equipmentRepository->expects($this->never())->method('save');

        $this->expectExceptionObject(EquipmentException::duplicateUnitLabel());

        new AddEquipmentUnit($equipmentRepository)($item->association->id, $item->id, 'm1', EquipmentState::InService);
    }
}
