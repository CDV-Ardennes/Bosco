<?php
declare(strict_types=1);

namespace App\Tests\Unit\Application\Inventory;

use App\Application\Inventory\RemoveEquipmentUnit;
use App\Domain\Exception\EquipmentException;
use App\Domain\Model\Equipment;
use App\Domain\Model\EquipmentState;
use App\Domain\Model\ProcessingMode;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\Service\PhotoStorage;
use App\Domain\ValueObject\Id\EquipmentUnitId;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(RemoveEquipmentUnit::class)]
final class RemoveEquipmentUnitTest extends EquipmentUseCaseTestCase
{
    public function testItRemovesTheUnitAndSavesAndDeletesThePhotosOfTheUnit(): void
    {
        $item = Equipment::pooled(self::category(ProcessingMode::Pooled), self::details());
        $unit = $item->addUnit('M1', EquipmentState::InService);
        $equipmentRepository = $this->createMock(EquipmentRepository::class);
        $equipmentRepository->expects($this->once())->method('get')->with($item->association->id, $item->id)->willReturn($item);
        $equipmentRepository->expects($this->once())->method('save')->with($item);
        $photoStorage = $this->createMock(PhotoStorage::class);
        $photoStorage->expects($this->once())->method('deleteDirectory')->with($item->association->id.'/'.$item->id.'/'.$unit->id);

        new RemoveEquipmentUnit($equipmentRepository, $photoStorage)($item->association->id, $item->id, $unit->id);

        self::assertSame([], $item->units());
    }

    public function testItDoesNotSaveWhenTheUnitIsNotFound(): void
    {
        $item = Equipment::pooled(self::category(ProcessingMode::Pooled), self::details());
        $equipmentRepository = $this->createMock(EquipmentRepository::class);
        $equipmentRepository->method('get')->willReturn($item);
        $equipmentRepository->expects($this->never())->method('save');
        $photoStorage = $this->createMock(PhotoStorage::class);
        $photoStorage->expects($this->never())->method('deleteDirectory');

        $this->expectException(EquipmentException::class);

        new RemoveEquipmentUnit($equipmentRepository, $photoStorage)($item->association->id, $item->id, EquipmentUnitId::create());
    }
}
