<?php
declare(strict_types=1);

namespace App\Tests\Unit\Application\Inventory;

use App\Application\Inventory\ValidateInventorySheet;
use App\Domain\Exception\InventoryException;
use App\Domain\Model\EquipmentState;
use App\Domain\Model\InventorySheetStatus;
use App\Domain\Repository\InventoryRepository;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(ValidateInventorySheet::class)]
final class ValidateInventorySheetTest extends InventoryUseCaseTestCase
{
    public function testItValidatesADraftAndAppliesItToTheEquipment(): void
    {
        $item = self::pooled('M1');
        $unit = $item->units()[0];
        $inventory = self::inventoryOf($item);
        $sheet = $inventory->recordSheet($unit, null, EquipmentState::OutOfService, 'Torn strap.', self::user($item));
        $inventoryRepository = $this->createMock(InventoryRepository::class);
        $inventoryRepository->method('get')->willReturn($inventory);
        $inventoryRepository->expects($this->once())->method('save')->with($inventory);

        new ValidateInventorySheet($inventoryRepository, $this->saver(inventoryRepository: $inventoryRepository))(
            $item->association->id, $inventory->id, $sheet->id, self::user($item),
        );

        self::assertSame(InventorySheetStatus::Validated, $sheet->status);
        self::assertSame('Torn strap.', $sheet->comment);
        self::assertSame(EquipmentState::OutOfService, $unit->state);
    }

    public function testAValidatedSheetIsRefused(): void
    {
        $item = self::quantity();
        $inventory = self::inventoryOf($item);
        $sheet = $inventory->recordSheet(null, 22, null, null, self::user($item));
        $inventory->validateSheet($sheet->id, self::user($item));
        $inventoryRepository = $this->createMock(InventoryRepository::class);
        $inventoryRepository->method('get')->willReturn($inventory);
        $inventoryRepository->expects($this->never())->method('save');

        $this->expectException(InventoryException::class);

        new ValidateInventorySheet($inventoryRepository, $this->saver(inventoryRepository: $inventoryRepository))(
            $item->association->id, $inventory->id, $sheet->id, self::user($item),
        );
    }
}
