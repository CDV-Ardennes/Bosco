<?php
declare(strict_types=1);

namespace App\Tests\Unit\Application\Inventory;

use App\Application\Inventory\PhotoUpload;
use App\Application\Inventory\UpdateInventorySheet;
use App\Domain\Exception\InventoryException;
use App\Domain\Model\EquipmentState;
use App\Domain\Model\InventorySheetStatus;
use App\Domain\Repository\InventoryRepository;
use App\Domain\Service\PhotoStorage;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(UpdateInventorySheet::class)]
final class UpdateInventorySheetTest extends InventoryUseCaseTestCase
{
    public function testItChangesAndValidatesADraft(): void
    {
        $item = self::pooled('M1');
        $unit = $item->units()[0];
        $inventory = self::inventoryOf($item);
        $sheet = $inventory->recordSheet($unit, null, EquipmentState::InService, null, self::user($item));
        $inventoryRepository = $this->createMock(InventoryRepository::class);
        $inventoryRepository->method('get')->willReturn($inventory);
        $inventoryRepository->expects($this->once())->method('save')->with($inventory);

        new UpdateInventorySheet($inventoryRepository, $this->saver(inventoryRepository: $inventoryRepository))(
            $item->association->id, $inventory->id, $sheet->id, null, EquipmentState::OutOfService, 'Torn strap.', null, true, self::user($item),
        );

        self::assertSame(InventorySheetStatus::Validated, $sheet->status);
        self::assertSame('Torn strap.', $sheet->comment);
        self::assertSame(EquipmentState::OutOfService, $unit->state);
    }

    public function testANewPhotoReplacesThePreviousOne(): void
    {
        $item = self::individual();
        $inventory = self::inventoryOf($item);
        $sheet = $inventory->recordSheet(null, null, EquipmentState::InService, null, self::user($item));
        $inventory->attachPhoto($sheet->id, 'previous.png');
        $inventoryRepository = self::createStub(InventoryRepository::class);
        $inventoryRepository->method('get')->willReturn($inventory);
        $photoStorage = $this->createMock(PhotoStorage::class);
        $photoStorage->expects($this->once())->method('store');
        $photoStorage->expects($this->once())->method('delete')->with('previous.png');

        new UpdateInventorySheet($inventoryRepository, $this->saver(inventoryRepository: $inventoryRepository, photoStorage: $photoStorage))(
            $item->association->id, $inventory->id, $sheet->id, null, EquipmentState::InService, null, new PhotoUpload(self::photo(), 'jpg'), false, self::user($item),
        );

        self::assertStringEndsWith($sheet->id.'.jpg', (string) $sheet->photoPath);
    }

    public function testAValidatedSheetDoesNotChange(): void
    {
        $item = self::quantity();
        $inventory = self::inventoryOf($item);
        $sheet = $inventory->recordSheet(null, 22, null, null, self::user($item));
        $inventory->validateSheet($sheet->id, self::user($item));
        $inventoryRepository = $this->createMock(InventoryRepository::class);
        $inventoryRepository->method('get')->willReturn($inventory);
        $inventoryRepository->expects($this->never())->method('save');

        $this->expectException(InventoryException::class);

        new UpdateInventorySheet($inventoryRepository, $this->saver(inventoryRepository: $inventoryRepository))(
            $item->association->id, $inventory->id, $sheet->id, 21, null, null, null, true, self::user($item),
        );
    }
}
