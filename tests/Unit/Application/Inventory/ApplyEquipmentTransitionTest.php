<?php
declare(strict_types=1);

namespace App\Tests\Unit\Application\Inventory;

use App\Application\Inventory\ApplyEquipmentTransition;
use App\Domain\Exception\EquipmentException;
use App\Domain\Model\Equipment;
use App\Domain\Model\EquipmentState;
use App\Domain\Model\ProcessingMode;
use App\Domain\Repository\EquipmentRepository;
use Finite\StateMachine;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(ApplyEquipmentTransition::class)]
final class ApplyEquipmentTransitionTest extends EquipmentUseCaseTestCase
{
    public function testItAppliesTheTransitionAndSaves(): void
    {
        $item = Equipment::quantity(self::category(ProcessingMode::Quantity), self::details(), 1, EquipmentState::Planned);
        $equipmentRepository = $this->createMock(EquipmentRepository::class);
        $equipmentRepository->expects($this->once())->method('get')->with($item->association->id, $item->id)->willReturn($item);
        $equipmentRepository->expects($this->once())->method('save')->with($item);

        new ApplyEquipmentTransition($equipmentRepository, new StateMachine())($item->association->id, $item->id, null, EquipmentState::COMMISSION);

        self::assertSame(EquipmentState::InService, $item->state);
    }

    public function testItDoesNotSaveARefusedTransition(): void
    {
        $item = Equipment::quantity(self::category(ProcessingMode::Quantity), self::details(), 1, EquipmentState::Planned);
        $equipmentRepository = $this->createMock(EquipmentRepository::class);
        $equipmentRepository->method('get')->willReturn($item);
        $equipmentRepository->expects($this->never())->method('save');

        $this->expectException(EquipmentException::class);

        new ApplyEquipmentTransition($equipmentRepository, new StateMachine())($item->association->id, $item->id, null, EquipmentState::RETURN_TO_SERVICE);
    }

    public function testItAppliesTheTransitionToTheUnitAndSaves(): void
    {
        $item = Equipment::pooled(self::category(ProcessingMode::Pooled), self::details());
        $unit = $item->addUnit('M1', EquipmentState::InService);
        $equipmentRepository = $this->createMock(EquipmentRepository::class);
        $equipmentRepository->expects($this->once())->method('get')->with($item->association->id, $item->id)->willReturn($item);
        $equipmentRepository->expects($this->once())->method('save')->with($item);

        new ApplyEquipmentTransition($equipmentRepository, new StateMachine())($item->association->id, $item->id, $unit->id, EquipmentState::SEND_TO_MAINTENANCE, 'Je resserre la vis de la barre.');

        self::assertSame(EquipmentState::InMaintenance, $unit->state);
        self::assertSame('Je resserre la vis de la barre.', $unit->statusComment);
    }

    public function testItDoesNotSaveARefusedTransitionOfAUnit(): void
    {
        $item = Equipment::pooled(self::category(ProcessingMode::Pooled), self::details());
        $unit = $item->addUnit('M1', EquipmentState::InService);
        $equipmentRepository = $this->createMock(EquipmentRepository::class);
        $equipmentRepository->method('get')->willReturn($item);
        $equipmentRepository->expects($this->never())->method('save');

        $this->expectException(EquipmentException::class);

        new ApplyEquipmentTransition($equipmentRepository, new StateMachine())($item->association->id, $item->id, $unit->id, EquipmentState::COMMISSION);
    }
}
