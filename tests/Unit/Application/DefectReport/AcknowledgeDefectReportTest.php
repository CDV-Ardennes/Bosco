<?php
declare(strict_types=1);

namespace App\Tests\Unit\Application\DefectReport;

use App\Application\DefectReport\AcknowledgeDefectReport;
use App\Domain\Exception\DefectReportException;
use App\Domain\Model\DefectReport;
use App\Domain\Model\DefectReportStatus;
use App\Domain\Model\Equipment;
use App\Domain\Model\EquipmentState;
use App\Domain\Model\EquipmentUnit;
use App\Domain\Repository\DefectReportRepository;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\ValueObject\Email;
use App\Domain\ValueObject\Reporter;
use App\Tests\Unit\Application\Inventory\InventoryUseCaseTestCase;
use Finite\StateMachine;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(AcknowledgeDefectReport::class)]
final class AcknowledgeDefectReportTest extends InventoryUseCaseTestCase
{
    public function testItAcknowledgesTheReportWithoutChangingTheState(): void
    {
        $item = self::individual();
        $report = self::report($item);
        $defectReportRepository = $this->createMock(DefectReportRepository::class);
        $defectReportRepository->expects($this->once())->method('get')->with($item->association->id, $report->id)->willReturn($report);
        $defectReportRepository->expects($this->once())->method('save')->with($report);
        $member = self::user($item);

        $this->useCase($defectReportRepository)($item->association->id, $report->id, false, $member);

        self::assertSame(DefectReportStatus::Acknowledged, $report->status);
        self::assertSame($member, $report->processedBy);
        self::assertSame(EquipmentState::InService, $item->state);
    }

    public function testItPutsAnIndividualEquipmentOutOfServiceInTheSameTransaction(): void
    {
        $item = self::individual();
        $report = self::report($item);
        $defectReportRepository = self::createStub(DefectReportRepository::class);
        $defectReportRepository->method('get')->willReturn($report);
        $equipmentRepository = $this->createMock(EquipmentRepository::class);
        $equipmentRepository->expects($this->once())->method('save')->with($item);
        $transactions = 0;

        $this->useCase($defectReportRepository, $equipmentRepository, $transactions)($item->association->id, $report->id, true, self::user($item));

        self::assertSame(EquipmentState::OutOfService, $item->state);
        self::assertSame(DefectReportStatus::Acknowledged, $report->status);
        self::assertSame(1, $transactions);
    }

    public function testItPutsTheReportedUnitOutOfService(): void
    {
        $item = self::pooled('M1', 'M2');
        [$m1, $m2] = $item->units();
        $report = self::report($item, $m2);
        $defectReportRepository = self::createStub(DefectReportRepository::class);
        $defectReportRepository->method('get')->willReturn($report);

        $this->useCase($defectReportRepository)($item->association->id, $report->id, true, self::user($item));

        self::assertSame(EquipmentState::InService, $m1->state);
        self::assertSame(EquipmentState::OutOfService, $m2->state);
    }

    public function testAQuantityEquipmentIsNotPutOutOfService(): void
    {
        $item = self::quantity();
        $report = self::report($item);
        $defectReportRepository = $this->createMock(DefectReportRepository::class);
        $defectReportRepository->method('get')->willReturn($report);
        $defectReportRepository->expects($this->never())->method('save');

        try {
            $this->useCase($defectReportRepository)($item->association->id, $report->id, true, self::user($item));
            self::fail('The acknowledgement must be refused.');
        } catch (DefectReportException $e) {
            self::assertEquals(DefectReportException::cannotPutOutOfService(), $e);
        }

        self::assertSame(EquipmentState::InService, $item->state);
        self::assertTrue($report->isPending());
    }

    public function testAnItemAlreadyOutOfServiceIsRefused(): void
    {
        $item = self::individual();
        $report = self::report($item);
        $item->changeStateTo(new StateMachine(), EquipmentState::OutOfService);
        $defectReportRepository = self::createStub(DefectReportRepository::class);
        $defectReportRepository->method('get')->willReturn($report);

        $this->expectExceptionObject(DefectReportException::cannotPutOutOfService());

        $this->useCase($defectReportRepository)($item->association->id, $report->id, true, self::user($item));
    }

    public function testAProcessedReportLeavesTheEquipmentUntouched(): void
    {
        $item = self::individual();
        $report = self::report($item);
        $report->ignore(self::user($item));
        $defectReportRepository = self::createStub(DefectReportRepository::class);
        $defectReportRepository->method('get')->willReturn($report);

        try {
            $this->useCase($defectReportRepository)($item->association->id, $report->id, true, self::user($item));
            self::fail('The acknowledgement must be refused.');
        } catch (DefectReportException $e) {
            self::assertEquals(DefectReportException::alreadyProcessed(), $e);
        }

        self::assertSame(EquipmentState::InService, $item->state);
        self::assertSame(DefectReportStatus::Ignored, $report->status);
    }

    private function useCase(DefectReportRepository $defectReportRepository, ?EquipmentRepository $equipmentRepository = null, int &$transactions = 0): AcknowledgeDefectReport
    {
        return new AcknowledgeDefectReport(
            $defectReportRepository,
            $equipmentRepository ?? self::createStub(EquipmentRepository::class),
            self::transactionRunner($transactions),
            new StateMachine(),
        );
    }

    private static function report(Equipment $equipment, ?EquipmentUnit $unit = null): DefectReport
    {
        return DefectReport::submit($equipment, $unit, 'Broken', 'It is broken.', new Reporter('Camille', 'Martin', new Email('camille@example.com')));
    }
}
