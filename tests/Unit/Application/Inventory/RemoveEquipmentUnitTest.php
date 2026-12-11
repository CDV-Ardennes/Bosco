<?php
declare(strict_types=1);

namespace App\Tests\Unit\Application\Inventory;

use App\Application\Inventory\RemoveEquipmentUnit;
use App\Domain\Exception\EquipmentException;
use App\Domain\Model\Equipment;
use App\Domain\Model\EquipmentState;
use App\Domain\Model\ProcessingMode;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\ValueObject\Id\EquipmentUnitId;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(RemoveEquipmentUnit::class)]
final class RemoveEquipmentUnitTest extends EquipmentUseCaseTestCase
{
    public function testItRemovesTheUnitAndSaves(): void
    {
        $item = Equipment::pooled(self::category(ProcessingMode::Pooled), self::details());
        $unit = $item->addUnit('M1', EquipmentState::InService);
        $repository = $this->createMock(EquipmentRepository::class);
        $repository->expects($this->once())->method('get')->with($item->associationId, $item->id)->willReturn($item);
        $repository->expects($this->once())->method('save')->with($item);

        new RemoveEquipmentUnit($repository)($item->associationId, $item->id, $unit->id);

        self::assertSame([], $item->units());
    }

    public function testItDoesNotSaveWhenTheUnitIsNotFound(): void
    {
        $item = Equipment::pooled(self::category(ProcessingMode::Pooled), self::details());
        $repository = $this->createMock(EquipmentRepository::class);
        $repository->method('get')->willReturn($item);
        $repository->expects($this->never())->method('save');

        $this->expectException(EquipmentException::class);

        new RemoveEquipmentUnit($repository)($item->associationId, $item->id, EquipmentUnitId::create());
    }
}
