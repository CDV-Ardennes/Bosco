<?php
declare(strict_types=1);

namespace App\Tests\Unit\Application\Inventory;

use App\Application\Inventory\StartInventory;
use App\Domain\Exception\InventoryException;
use App\Domain\Model\EquipmentState;
use App\Domain\Model\Inventory;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\Repository\InventoryRepository;
use Finite\StateMachine;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(StartInventory::class)]
final class StartInventoryTest extends InventoryUseCaseTestCase
{
    public function testItStartsASessionWhenNoneIsInProgress(): void
    {
        $item = self::quantity();
        $user = self::user($item);
        $equipmentRepository = $this->createMock(EquipmentRepository::class);
        $equipmentRepository->expects($this->once())->method('get')->with($item->association->id, $item->id)->willReturn($item);
        $inventoryRepository = $this->createMock(InventoryRepository::class);
        $inventoryRepository->expects($this->once())->method('findInProgress')->with($item->association->id, $item->id)->willReturn(null);
        $inventoryRepository->expects($this->once())->method('save')->with(self::isInstanceOf(Inventory::class));

        $inventory = new StartInventory($equipmentRepository, $inventoryRepository)($item->association->id, $item->id, $user);

        self::assertSame($item, $inventory->equipment);
        self::assertSame($user, $inventory->startedBy);
        self::assertTrue($inventory->isInProgress());
    }

    public function testItResumesTheSessionInProgress(): void
    {
        $item = self::quantity();
        $inProgress = self::inventoryOf($item);
        $equipmentRepository = self::createStub(EquipmentRepository::class);
        $equipmentRepository->method('get')->willReturn($item);
        $inventoryRepository = $this->createMock(InventoryRepository::class);
        $inventoryRepository->method('findInProgress')->willReturn($inProgress);
        $inventoryRepository->expects($this->never())->method('save');

        self::assertSame($inProgress, new StartInventory($equipmentRepository, $inventoryRepository)($item->association->id, $item->id, null));
    }

    public function testItRefusesADecommissionedEquipment(): void
    {
        $item = self::individual(EquipmentState::Planned);
        $item->changeStateTo(new StateMachine(), EquipmentState::Decommissioned);
        $equipmentRepository = self::createStub(EquipmentRepository::class);
        $equipmentRepository->method('get')->willReturn($item);
        $inventoryRepository = $this->createMock(InventoryRepository::class);
        $inventoryRepository->method('findInProgress')->willReturn(null);
        $inventoryRepository->expects($this->never())->method('save');

        $this->expectException(InventoryException::class);

        new StartInventory($equipmentRepository, $inventoryRepository)($item->association->id, $item->id, null);
    }
}
