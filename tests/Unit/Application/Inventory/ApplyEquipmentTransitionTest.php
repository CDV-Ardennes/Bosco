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
        $repository = $this->createMock(EquipmentRepository::class);
        $repository->expects($this->once())->method('get')->with($item->associationId, $item->id)->willReturn($item);
        $repository->expects($this->once())->method('save')->with($item);

        new ApplyEquipmentTransition($repository, new StateMachine())($item->associationId, $item->id, EquipmentState::COMMISSION);

        self::assertSame(EquipmentState::InService, $item->state);
    }

    public function testItDoesNotSaveARefusedTransition(): void
    {
        $item = Equipment::quantity(self::category(ProcessingMode::Quantity), self::details(), 1, EquipmentState::Planned);
        $repository = $this->createMock(EquipmentRepository::class);
        $repository->method('get')->willReturn($item);
        $repository->expects($this->never())->method('save');

        $this->expectException(EquipmentException::class);

        new ApplyEquipmentTransition($repository, new StateMachine())($item->associationId, $item->id, EquipmentState::RETURN_TO_SERVICE);
    }
}
