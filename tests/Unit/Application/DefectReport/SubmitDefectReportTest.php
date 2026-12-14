<?php
declare(strict_types=1);

namespace App\Tests\Unit\Application\DefectReport;

use App\Application\DefectReport\SubmitDefectReport;
use App\Application\Photo\PhotoUpload;
use App\Domain\Exception\DefectReportException;
use App\Domain\Model\DefectReport;
use App\Domain\Model\DefectReportStatus;
use App\Domain\Model\EquipmentState;
use App\Domain\Model\Notification;
use App\Domain\Repository\DefectReportRepository;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\Repository\NotificationRepository;
use App\Domain\Service\NotificationMailer;
use App\Domain\Service\PhotoStorage;
use App\Domain\ValueObject\Email;
use App\Domain\ValueObject\Reporter;
use App\Tests\Unit\Application\Inventory\InventoryUseCaseTestCase;
use Finite\StateMachine;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(SubmitDefectReport::class)]
final class SubmitDefectReportTest extends InventoryUseCaseTestCase
{
    public function testItSavesAPendingReportOfTheEquipment(): void
    {
        $item = self::individual();
        $equipmentRepository = $this->createMock(EquipmentRepository::class);
        $equipmentRepository->expects($this->once())->method('get')->with($item->association->id, $item->id)->willReturn($item);
        $defectReportRepository = $this->createMock(DefectReportRepository::class);
        $defectReportRepository->expects($this->once())->method('save')->with(self::isInstanceOf(DefectReport::class));

        $report = new SubmitDefectReport($equipmentRepository, $defectReportRepository, self::createStub(PhotoStorage::class), self::notifyAssociation())(
            $item->association->id, $item->id, null, 'Flat tyre', 'Rear left.', self::reporter(), null,
        );

        self::assertSame(DefectReportStatus::Pending, $report->status);
        self::assertSame($item, $report->equipment);
        self::assertNull($report->photoPath);
    }

    public function testItNotifiesTheAdminsAndSendsTheEmail(): void
    {
        $item = self::individual();
        $equipmentRepository = self::createStub(EquipmentRepository::class);
        $equipmentRepository->method('get')->willReturn($item);
        $saved = null;
        $notificationRepository = $this->createMock(NotificationRepository::class);
        $notificationRepository->expects($this->once())->method('save')->willReturnCallback(static function (Notification $notification) use (&$saved): void {
            $saved = $notification;
        });
        $notificationMailer = $this->createMock(NotificationMailer::class);
        $notificationMailer->expects($this->once())->method('sendToAdmins')->with(self::callback(static function (Notification $notification) use (&$saved): bool {
            return $notification === $saved;
        }));

        $report = new SubmitDefectReport($equipmentRepository, self::createStub(DefectReportRepository::class), self::createStub(PhotoStorage::class), self::notifyAssociation($notificationRepository, $notificationMailer))(
            $item->association->id, $item->id, null, 'Flat tyre', 'Rear left.', self::reporter(), null,
        );

        self::assertInstanceOf(Notification::class, $saved);
        self::assertSame('notification.new_defect_report.title', $saved->title);
        self::assertSame(['%title%' => 'Flat tyre', '%equipment%' => $item->name], $saved->parameters);
        self::assertSame('defect_report_show', $saved->actionRoute);
        self::assertSame(['id' => (string) $report->id], $saved->actionParams);
    }

    public function testItFindsTheUnitInTheEquipment(): void
    {
        $item = self::pooled('M1', 'M2');
        $unit = $item->units()[1];
        $equipmentRepository = self::createStub(EquipmentRepository::class);
        $equipmentRepository->method('get')->willReturn($item);

        $report = new SubmitDefectReport($equipmentRepository, self::createStub(DefectReportRepository::class), self::createStub(PhotoStorage::class), self::notifyAssociation())(
            $item->association->id, $item->id, $unit->id, 'Torn strap', 'Torn.', self::reporter(), null,
        );

        self::assertSame($unit, $report->unit);
    }

    public function testItStoresThePhotoInTheDirectoryOfTheEquipment(): void
    {
        $item = self::individual();
        $equipmentRepository = self::createStub(EquipmentRepository::class);
        $equipmentRepository->method('get')->willReturn($item);
        $photo = self::photo();
        $photoStorage = $this->createMock(PhotoStorage::class);
        $photoStorage->expects($this->once())->method('store')->with(self::stringStartsWith($item->association->id.'/'.$item->id.'/defect-reports/'), $photo);
        $photoStorage->expects($this->never())->method('delete');

        $report = new SubmitDefectReport($equipmentRepository, self::createStub(DefectReportRepository::class), $photoStorage, self::notifyAssociation())(
            $item->association->id, $item->id, null, 'Flat tyre', 'Rear left.', self::reporter(), new PhotoUpload($photo, 'jpg'),
        );

        self::assertSame($report->photoPathFor('jpg'), $report->photoPath);
    }

    public function testItDeletesThePhotoWhenTheSavingFails(): void
    {
        $item = self::individual();
        $equipmentRepository = self::createStub(EquipmentRepository::class);
        $equipmentRepository->method('get')->willReturn($item);
        $defectReportRepository = self::createStub(DefectReportRepository::class);
        $defectReportRepository->method('save')->willThrowException(new \RuntimeException('Database down.'));
        $stored = null;
        $photoStorage = $this->createMock(PhotoStorage::class);
        $photoStorage->expects($this->once())->method('store')->willReturnCallback(static function (string $path) use (&$stored): void {
            $stored = $path;
        });
        $photoStorage->expects($this->once())->method('delete')->willReturnCallback(static function (string $path) use (&$stored): void {
            self::assertSame($stored, $path);
        });

        $notificationRepository = $this->createMock(NotificationRepository::class);
        $notificationRepository->expects($this->never())->method('save');

        $this->expectExceptionMessage('Database down.');

        new SubmitDefectReport($equipmentRepository, $defectReportRepository, $photoStorage, self::notifyAssociation($notificationRepository))(
            $item->association->id, $item->id, null, 'Flat tyre', 'Rear left.', self::reporter(), new PhotoUpload(self::photo(), 'jpg'),
        );
    }

    public function testADecommissionedEquipmentStoresNoPhoto(): void
    {
        $item = self::individual();
        $item->applyTransition(new StateMachine(), EquipmentState::DECOMMISSION);
        $equipmentRepository = self::createStub(EquipmentRepository::class);
        $equipmentRepository->method('get')->willReturn($item);
        $photoStorage = $this->createMock(PhotoStorage::class);
        $photoStorage->expects($this->never())->method('store');

        $this->expectExceptionObject(DefectReportException::equipmentDecommissioned());

        new SubmitDefectReport($equipmentRepository, self::createStub(DefectReportRepository::class), $photoStorage, self::notifyAssociation())(
            $item->association->id, $item->id, null, 'Flat tyre', 'Rear left.', self::reporter(), new PhotoUpload(self::photo(), 'jpg'),
        );
    }

    private static function reporter(): Reporter
    {
        return new Reporter('Camille', 'Martin', new Email('camille@example.com'));
    }
}
