<?php
declare(strict_types=1);

namespace App\Tests\Unit\Application\DefectReport;

use App\Application\DefectReport\SubmitDefectReport;
use App\Application\Photo\PhotoUpload;
use App\Domain\Exception\DefectReportException;
use App\Domain\Model\DefectReport;
use App\Domain\Model\DefectReportStatus;
use App\Domain\Model\EquipmentState;
use App\Domain\Repository\DefectReportRepository;
use App\Domain\Repository\EquipmentRepository;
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

        $report = new SubmitDefectReport($equipmentRepository, $defectReportRepository, self::createStub(PhotoStorage::class))(
            $item->association->id, $item->id, null, 'Flat tyre', 'Rear left.', self::reporter(), null,
        );

        self::assertSame(DefectReportStatus::Pending, $report->status);
        self::assertSame($item, $report->equipment);
        self::assertNull($report->photoPath);
    }

    public function testItFindsTheUnitInTheEquipment(): void
    {
        $item = self::pooled('M1', 'M2');
        $unit = $item->units()[1];
        $equipmentRepository = self::createStub(EquipmentRepository::class);
        $equipmentRepository->method('get')->willReturn($item);

        $report = new SubmitDefectReport($equipmentRepository, self::createStub(DefectReportRepository::class), self::createStub(PhotoStorage::class))(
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

        $report = new SubmitDefectReport($equipmentRepository, self::createStub(DefectReportRepository::class), $photoStorage)(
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

        $this->expectExceptionMessage('Database down.');

        new SubmitDefectReport($equipmentRepository, $defectReportRepository, $photoStorage)(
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

        new SubmitDefectReport($equipmentRepository, self::createStub(DefectReportRepository::class), $photoStorage)(
            $item->association->id, $item->id, null, 'Flat tyre', 'Rear left.', self::reporter(), new PhotoUpload(self::photo(), 'jpg'),
        );
    }

    private static function reporter(): Reporter
    {
        return new Reporter('Camille', 'Martin', new Email('camille@example.com'));
    }
}
