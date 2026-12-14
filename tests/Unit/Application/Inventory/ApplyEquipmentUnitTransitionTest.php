<?php
declare(strict_types=1);

namespace App\Tests\Unit\Application\Inventory;

use App\Application\Inventory\ApplyEquipmentUnitTransition;
use App\Domain\Exception\EquipmentException;
use App\Domain\Model\Equipment;
use App\Domain\Model\EquipmentState;
use App\Domain\Model\ProcessingMode;
use App\Domain\Repository\EquipmentRepository;
use Finite\StateMachine;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(ApplyEquipmentUnitTransition::class)]
final class ApplyEquipmentUnitTransitionTest extends EquipmentUseCaseTestCase
{
    public function testItAppliesTheTransitionToTheUnitAndSaves(): void
    {
        $item = Equipment::pooled(self::category(ProcessingMode::Pooled), self::details());
        $unit = $item->addUnit('M1', EquipmentState::InService);
        $equipmentRepository = $this->createMock(EquipmentRepository::class);
        $equipmentRepository->expects($this->once())->method('get')->with($item->association->id, $item->id)->willReturn($item);
        $equipmentRepository->expects($this->once())->method('save')->with($item);

        new ApplyEquipmentUnitTransition($equipmentRepository, new StateMachine())($item->association->id, $item->id, $unit->id, EquipmentState::SEND_TO_MAINTENANCE, 'Je resserre la vis de la barre.');

        self::assertSame(EquipmentState::InMaintenance, $unit->state);
        self::assertSame('Je resserre la vis de la barre.', $unit->statusComment);
    }

    public function testItDoesNotSaveARefusedTransition(): void
    {
        $item = Equipment::pooled(self::category(ProcessingMode::Pooled), self::details());
        $unit = $item->addUnit('M1', EquipmentState::InService);
        $equipmentRepository = $this->createMock(EquipmentRepository::class);
        $equipmentRepository->method('get')->willReturn($item);
        $equipmentRepository->expects($this->never())->method('save');

        $this->expectException(EquipmentException::class);

        new ApplyEquipmentUnitTransition($equipmentRepository, new StateMachine())($item->association->id, $item->id, $unit->id, EquipmentState::COMMISSION);
    }
}
