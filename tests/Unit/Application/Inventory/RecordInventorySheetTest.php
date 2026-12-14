<?php
declare(strict_types=1);

namespace App\Tests\Unit\Application\Inventory;

use App\Application\Inventory\InventorySheetSaver;
use App\Application\Inventory\RecordInventorySheet;
use App\Application\Photo\PhotoUpload;
use App\Domain\Exception\EquipmentException;
use App\Domain\Model\EquipmentState;
use App\Domain\Model\InventorySheetStatus;
use App\Domain\Model\Notification;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\Repository\InventoryRepository;
use App\Domain\Repository\NotificationRepository;
use App\Domain\Service\NotificationMailer;
use App\Domain\Service\PhotoStorage;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(RecordInventorySheet::class)]
#[CoversClass(InventorySheetSaver::class)]
final class RecordInventorySheetTest extends InventoryUseCaseTestCase
{
    public function testADraftLeavesTheEquipmentUntouched(): void
    {
        $item = self::quantity(24);
        $inventory = self::inventoryOf($item);
        $inventoryRepository = $this->createMock(InventoryRepository::class);
        $inventoryRepository->expects($this->once())->method('get')->with($item->association->id, $inventory->id)->willReturn($inventory);
        $inventoryRepository->expects($this->once())->method('save')->with($inventory);
        $transactions = 0;

        $sheet = new RecordInventorySheet($inventoryRepository, $this->saver(inventoryRepository: $inventoryRepository, transactionRunner: self::transactionRunner($transactions)), self::notifyAssociation())(
            $item->association->id, $inventory->id, null, 22, null, 'Two lost.', null, false, self::user($item),
        );

        self::assertSame(InventorySheetStatus::Draft, $sheet->status);
        self::assertSame(22, $sheet->quantity);
        self::assertSame(24, $item->quantity);
        self::assertSame(1, $transactions);
    }

    public function testAValidatedQuantitySheetChangesTheQuantityInTheSameTransaction(): void
    {
        $item = self::quantity(24);
        $inventory = self::inventoryOf($item);
        $inventoryRepository = $this->createMock(InventoryRepository::class);
        $inventoryRepository->method('get')->willReturn($inventory);
        $inventoryRepository->expects($this->once())->method('save')->with($inventory);
        $equipmentRepository = $this->createMock(EquipmentRepository::class);
        $equipmentRepository->expects($this->once())->method('save')->with($item);
        $transactions = 0;

        $sheet = new RecordInventorySheet($inventoryRepository, $this->saver($equipmentRepository, $inventoryRepository, transactionRunner: self::transactionRunner($transactions)), self::notifyAssociation())(
            $item->association->id, $inventory->id, null, 22, null, null, null, true, self::user($item),
        );

        self::assertSame(InventorySheetStatus::Validated, $sheet->status);
        self::assertSame(22, $item->quantity);
        self::assertSame(1, $transactions);
    }

    public function testAValidatedUnitSheetPutsTheUnitOutOfService(): void
    {
        $item = self::pooled('M1', 'M2');
        [$m1, $m2] = $item->units();
        $inventory = self::inventoryOf($item);
        $inventoryRepository = self::createStub(InventoryRepository::class);
        $inventoryRepository->method('get')->willReturn($inventory);
        $useCase = new RecordInventorySheet($inventoryRepository, $this->saver(inventoryRepository: $inventoryRepository), self::notifyAssociation());

        $useCase($item->association->id, $inventory->id, $m1->id, null, EquipmentState::OutOfService, 'Torn strap.', null, true, self::user($item));
        $useCase($item->association->id, $inventory->id, $m2->id, null, EquipmentState::InService, null, null, true, self::user($item));

        self::assertSame(EquipmentState::OutOfService, $m1->state);
        self::assertSame(EquipmentState::InService, $m2->state);
        self::assertSame('Torn strap.', $m1->statusComment, 'The comment of the sheet is the status comment.');
        self::assertNull($m2->statusComment);
    }

    public function testADraftLeavesTheStatusCommentUntouched(): void
    {
        $item = self::pooled('M1');
        [$m1] = $item->units();
        $inventory = self::inventoryOf($item);
        $inventoryRepository = self::createStub(InventoryRepository::class);
        $inventoryRepository->method('get')->willReturn($inventory);

        new RecordInventorySheet($inventoryRepository, $this->saver(inventoryRepository: $inventoryRepository), self::notifyAssociation())(
            $item->association->id, $inventory->id, $m1->id, null, EquipmentState::OutOfService, 'Torn strap.', null, false, self::user($item),
        );

        self::assertNull($m1->statusComment);
    }

    public function testAValidatedIndividualSheetAppliesTheTransitionToTheState(): void
    {
        $item = self::individual();
        $inventory = self::inventoryOf($item);
        $inventoryRepository = self::createStub(InventoryRepository::class);
        $inventoryRepository->method('get')->willReturn($inventory);

        new RecordInventorySheet($inventoryRepository, $this->saver(inventoryRepository: $inventoryRepository), self::notifyAssociation())(
            $item->association->id, $inventory->id, null, null, EquipmentState::InMaintenance, null, null, true, self::user($item),
        );

        self::assertSame(EquipmentState::InMaintenance, $item->state);
    }

    public function testItStoresThePhotoOfTheSheet(): void
    {
        $item = self::individual();
        $inventory = self::inventoryOf($item);
        $inventoryRepository = self::createStub(InventoryRepository::class);
        $inventoryRepository->method('get')->willReturn($inventory);
        $contents = self::photo();
        $photoStorage = $this->createMock(PhotoStorage::class);
        $photoStorage->expects($this->once())->method('store')->with(self::stringStartsWith($item->association->id.'/'.$item->id.'/'), $contents);
        $photoStorage->expects($this->never())->method('delete');

        $sheet = new RecordInventorySheet($inventoryRepository, $this->saver(inventoryRepository: $inventoryRepository, photoStorage: $photoStorage), self::notifyAssociation())(
            $item->association->id, $inventory->id, null, null, EquipmentState::InService, null, new PhotoUpload($contents, 'jpg'), false, self::user($item),
        );

        self::assertSame($item->association->id.'/'.$item->id.'/'.$sheet->id.'.jpg', $sheet->photoPath);
    }

    public function testARefusedTransitionSavesNothingAndDeletesThePhoto(): void
    {
        $item = self::individual(EquipmentState::Planned);
        $inventory = self::inventoryOf($item);
        $inventoryRepository = $this->createMock(InventoryRepository::class);
        $inventoryRepository->method('get')->willReturn($inventory);
        $inventoryRepository->expects($this->never())->method('save');
        $photoStorage = $this->createMock(PhotoStorage::class);
        $photoStorage->expects($this->once())->method('store');
        $photoStorage->expects($this->once())->method('delete');
        $transactions = 0;

        try {
            new RecordInventorySheet($inventoryRepository, $this->saver(inventoryRepository: $inventoryRepository, photoStorage: $photoStorage, transactionRunner: self::transactionRunner($transactions)), self::notifyAssociation())(
                $item->association->id, $inventory->id, null, null, EquipmentState::OutOfService, null, new PhotoUpload(self::photo(), 'jpg'), true, self::user($item),
            );
            self::fail('A refused transition was saved.');
        } catch (EquipmentException) {
        }

        self::assertSame(EquipmentState::Planned, $item->state);
        self::assertSame(0, $transactions);
    }

    public function testANewDraftNotifiesTheAdminsWithoutAnEmail(): void
    {
        $item = self::pooled('M1');
        $inventory = self::inventoryOf($item);
        $inventoryRepository = self::createStub(InventoryRepository::class);
        $inventoryRepository->method('get')->willReturn($inventory);
        $notificationRepository = $this->createMock(NotificationRepository::class);
        $notificationRepository->expects($this->once())->method('save')->with(self::callback(static function (Notification $notification) use ($item, $inventory): bool {
            self::assertSame($item->association, $notification->association);
            self::assertSame('notification.new_draft_inventory_sheet.description_unit', $notification->description);
            self::assertSame(['%equipment%' => $item->name, '%author%' => 'Jane Doe', '%unit%' => 'M1'], $notification->parameters);
            self::assertSame('inventory_show', $notification->actionRoute);
            self::assertSame(['id' => (string) $item->id, 'inventoryId' => (string) $inventory->id], $notification->actionParams);

            return true;
        }));
        $notificationMailer = $this->createMock(NotificationMailer::class);
        $notificationMailer->expects($this->never())->method('sendToAdmins');

        new RecordInventorySheet($inventoryRepository, $this->saver(inventoryRepository: $inventoryRepository), self::notifyAssociation($notificationRepository, $notificationMailer))(
            $item->association->id, $inventory->id, $item->units()[0]->id, null, EquipmentState::InService, null, null, false, self::user($item),
        );
    }

    public function testAValidatedSheetNotifiesNobody(): void
    {
        $item = self::individual();
        $inventory = self::inventoryOf($item);
        $inventoryRepository = self::createStub(InventoryRepository::class);
        $inventoryRepository->method('get')->willReturn($inventory);
        $notificationRepository = $this->createMock(NotificationRepository::class);
        $notificationRepository->expects($this->never())->method('save');

        new RecordInventorySheet($inventoryRepository, $this->saver(inventoryRepository: $inventoryRepository), self::notifyAssociation($notificationRepository))(
            $item->association->id, $inventory->id, null, null, EquipmentState::InMaintenance, null, null, true, self::user($item),
        );
    }
}
