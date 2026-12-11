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
        $repository = $this->createMock(EquipmentRepository::class);
        $repository->expects($this->once())->method('get')->with($item->associationId, $item->id)->willReturn($item);
        $repository->expects($this->once())->method('save')->with($item);

        $unit = new AddEquipmentUnit($repository)($item->associationId, $item->id, 'M1', EquipmentState::Planned);

        self::assertSame([$unit], $item->units());
        self::assertSame(EquipmentState::Planned, $unit->state);
    }

    public function testItDoesNotSaveADuplicateUnit(): void
    {
        $item = Equipment::pooled(self::category(ProcessingMode::Pooled), self::details());
        $item->addUnit('M1', EquipmentState::InService);
        $repository = $this->createMock(EquipmentRepository::class);
        $repository->method('get')->willReturn($item);
        $repository->expects($this->never())->method('save');

        $this->expectExceptionObject(EquipmentException::duplicateUnitLabel());

        new AddEquipmentUnit($repository)($item->associationId, $item->id, 'm1', EquipmentState::InService);
    }
}
