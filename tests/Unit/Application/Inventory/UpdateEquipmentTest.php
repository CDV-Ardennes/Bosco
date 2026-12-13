<?php
declare(strict_types=1);

namespace App\Tests\Unit\Application\Inventory;

use App\Application\Inventory\UpdateEquipment;
use App\Domain\Exception\EquipmentException;
use App\Domain\Model\Equipment;
use App\Domain\Model\EquipmentState;
use App\Domain\Model\ProcessingMode;
use App\Domain\Repository\EquipmentRepository;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(UpdateEquipment::class)]
final class UpdateEquipmentTest extends EquipmentUseCaseTestCase
{
    public function testItUpdatesTheDetailsAndTheQuantity(): void
    {
        $item = Equipment::quantity(self::category(ProcessingMode::Quantity), self::details(), 24, EquipmentState::InService);
        $equipmentRepository = $this->createMock(EquipmentRepository::class);
        $equipmentRepository->expects($this->once())->method('get')->with($item->association->id, $item->id)->willReturn($item);
        $equipmentRepository->expects($this->once())->method('save')->with($item);

        new UpdateEquipment($equipmentRepository)($item->association->id, $item->id, self::details('Plots'), 30, 'ignored');

        self::assertSame('Plots', $item->name);
        self::assertSame(30, $item->quantity);
        self::assertNull($item->serialNumber);
    }

    public function testItUpdatesTheSerialNumberOfAnIndividualEquipment(): void
    {
        $item = Equipment::individual(self::category(ProcessingMode::Individual), self::details(), 'AB-123-CD', EquipmentState::InService);
        $equipmentRepository = self::createStub(EquipmentRepository::class);
        $equipmentRepository->method('get')->willReturn($item);

        new UpdateEquipment($equipmentRepository)($item->association->id, $item->id, self::details('Minibus'), 12, null);

        self::assertSame('Minibus', $item->name);
        self::assertNull($item->serialNumber);
        self::assertNull($item->quantity);
    }

    public function testItUpdatesTheDetailsOfAPooledEquipment(): void
    {
        $item = Equipment::pooled(self::category(ProcessingMode::Pooled), self::details());
        $equipmentRepository = self::createStub(EquipmentRepository::class);
        $equipmentRepository->method('get')->willReturn($item);

        new UpdateEquipment($equipmentRepository)($item->association->id, $item->id, self::details('Gilets 50 N'));

        self::assertSame('Gilets 50 N', $item->name);
    }

    public function testItDoesNotSaveAnEquipmentThatIsNotFound(): void
    {
        $item = Equipment::pooled(self::category(ProcessingMode::Pooled), self::details());
        $equipmentRepository = $this->createMock(EquipmentRepository::class);
        $equipmentRepository->method('get')->willThrowException(EquipmentException::notFound($item->association->id, $item->id));
        $equipmentRepository->expects($this->never())->method('save');

        $this->expectException(EquipmentException::class);

        new UpdateEquipment($equipmentRepository)($item->association->id, $item->id, self::details());
    }
}
