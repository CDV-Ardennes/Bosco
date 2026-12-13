<?php
declare(strict_types=1);

namespace App\Tests\Unit\Application\DefectReport;

use App\Application\DefectReport\IgnoreDefectReport;
use App\Domain\Model\DefectReport;
use App\Domain\Model\DefectReportStatus;
use App\Domain\Model\EquipmentState;
use App\Domain\Repository\DefectReportRepository;
use App\Domain\ValueObject\Email;
use App\Domain\ValueObject\Reporter;
use App\Tests\Unit\Application\Inventory\InventoryUseCaseTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(IgnoreDefectReport::class)]
final class IgnoreDefectReportTest extends InventoryUseCaseTestCase
{
    public function testItIgnoresTheReportWithoutChangingTheEquipment(): void
    {
        $item = self::individual();
        $report = DefectReport::submit($item, null, 'Flat tyre', 'Rear left.', new Reporter('Camille', 'Martin', new Email('camille@example.com')));
        $member = self::user($item);
        $defectReportRepository = $this->createMock(DefectReportRepository::class);
        $defectReportRepository->expects($this->once())->method('get')->with($item->association->id, $report->id)->willReturn($report);
        $defectReportRepository->expects($this->once())->method('save')->with($report);

        new IgnoreDefectReport($defectReportRepository)($item->association->id, $report->id, $member);

        self::assertSame(DefectReportStatus::Ignored, $report->status);
        self::assertSame($member, $report->processedBy);
        self::assertSame(EquipmentState::InService, $item->state);
    }
}
