<?php
declare(strict_types=1);

namespace App\Tests\Unit\Application\Inventory;

use App\Application\Inventory\DeleteInventorySheet;
use App\Domain\Exception\InventoryException;
use App\Domain\Model\EquipmentState;
use App\Domain\Repository\InventoryRepository;
use App\Domain\Service\PhotoStorage;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(DeleteInventorySheet::class)]
final class DeleteInventorySheetTest extends InventoryUseCaseTestCase
{
    public function testItDeletesADraftAndItsPhoto(): void
    {
        $item = self::individual();
        $inventory = self::inventoryOf($item);
        $sheet = $inventory->recordSheet(null, null, EquipmentState::InService, null, self::user($item));
        $inventory->attachPhoto($sheet->id, 'photo.jpg');
        $inventoryRepository = $this->createMock(InventoryRepository::class);
        $inventoryRepository->method('get')->willReturn($inventory);
        $inventoryRepository->expects($this->once())->method('save')->with($inventory);
        $photoStorage = $this->createMock(PhotoStorage::class);
        $photoStorage->expects($this->once())->method('delete')->with('photo.jpg');

        new DeleteInventorySheet($inventoryRepository, $photoStorage)($item->association->id, $inventory->id, $sheet->id);

        self::assertSame([], $inventory->sheets());
    }

    public function testItDoesNotDeleteAValidatedSheet(): void
    {
        $item = self::individual();
        $inventory = self::inventoryOf($item);
        $sheet = $inventory->recordSheet(null, null, EquipmentState::InService, null, self::user($item));
        $inventory->validateSheet($sheet->id, self::user($item));
        $inventoryRepository = $this->createMock(InventoryRepository::class);
        $inventoryRepository->method('get')->willReturn($inventory);
        $inventoryRepository->expects($this->never())->method('save');

        $this->expectException(InventoryException::class);

        new DeleteInventorySheet($inventoryRepository, self::createStub(PhotoStorage::class))($item->association->id, $inventory->id, $sheet->id);
    }
}
