<?php
declare(strict_types=1);

namespace App\Tests\Unit\Application\Inventory;

use App\Application\Inventory\CloseInventory;
use App\Domain\Exception\InventoryException;
use App\Domain\Model\EquipmentState;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\Repository\InventoryRepository;
use Finite\StateMachine;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(CloseInventory::class)]
final class CloseInventoryTest extends InventoryUseCaseTestCase
{
    public function testTheUnitsWithoutASheetBecomeMissing(): void
    {
        $item = self::pooled('M1', 'M2', 'M3', 'M4', 'M5');
        [$m1, $m2, $m3, $m4, $m5] = $item->units();
        $stateMachine = new StateMachine();
        $item->applyUnitTransition($stateMachine, $m3->id, EquipmentState::DECOMMISSION);
        $item->applyUnitTransition($stateMachine, $m4->id, EquipmentState::DECLARE_MISSING);
        $item->applyUnitTransition($stateMachine, $m5->id, EquipmentState::PUT_OUT_OF_SERVICE);
        $inventory = self::inventoryOf($item);
        $sheet = $inventory->recordSheet($m1, null, EquipmentState::InService, null, self::user($item));
        $inventory->validateSheet($sheet->id, self::user($item));
        $user = self::user($item);
        $inventoryRepository = $this->createMock(InventoryRepository::class);
        $inventoryRepository->expects($this->once())->method('get')->with($item->association->id, $inventory->id)->willReturn($inventory);
        $inventoryRepository->expects($this->once())->method('save')->with($inventory);
        $equipmentRepository = $this->createMock(EquipmentRepository::class);
        $equipmentRepository->expects($this->once())->method('save')->with($item);
        $transactions = 0;

        new CloseInventory($equipmentRepository, $inventoryRepository, self::transactionRunner($transactions), $stateMachine)($item->association->id, $inventory->id, $user);

        self::assertFalse($inventory->isInProgress());
        self::assertSame($user, $inventory->closedBy);
        self::assertSame(
            [EquipmentState::InService, EquipmentState::Missing, EquipmentState::Decommissioned, EquipmentState::Missing, EquipmentState::Missing],
            [$m1->state, $m2->state, $m3->state, $m4->state, $m5->state],
        );
        self::assertSame(1, $transactions);
    }

    public function testItIsRefusedWhileASheetIsADraft(): void
    {
        $item = self::pooled('M1', 'M2');
        [$m1, $m2] = $item->units();
        $inventory = self::inventoryOf($item);
        $inventory->recordSheet($m1, null, EquipmentState::InService, null, self::user($item));
        $inventoryRepository = $this->createMock(InventoryRepository::class);
        $inventoryRepository->method('get')->willReturn($inventory);
        $inventoryRepository->expects($this->never())->method('save');

        try {
            new CloseInventory(self::createStub(EquipmentRepository::class), $inventoryRepository, self::transactionRunner(), new StateMachine())($item->association->id, $inventory->id, null);
            self::fail('A session with a draft was closed.');
        } catch (InventoryException) {
        }

        self::assertTrue($inventory->isInProgress());
        self::assertSame(EquipmentState::InService, $m2->state);
    }

    public function testAQuantitySessionIsClosedWithoutChangingTheEquipment(): void
    {
        $item = self::quantity(24);
        $inventory = self::inventoryOf($item);
        $inventoryRepository = self::createStub(InventoryRepository::class);
        $inventoryRepository->method('get')->willReturn($inventory);

        new CloseInventory(self::createStub(EquipmentRepository::class), $inventoryRepository, self::transactionRunner(), new StateMachine())($item->association->id, $inventory->id, null);

        self::assertFalse($inventory->isInProgress());
        self::assertSame(24, $item->quantity);
        self::assertSame(EquipmentState::InService, $item->state);
    }
}
