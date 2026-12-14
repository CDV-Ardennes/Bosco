<?php
declare(strict_types=1);

namespace App\Tests\Unit\Application\Notification;

use App\Application\Notification\NewDefectReportNotification;
use App\Application\Notification\NewDraftInventorySheetNotification;
use App\Domain\Model\DefectReport;
use App\Domain\Model\EquipmentState;
use App\Domain\ValueObject\Email;
use App\Domain\ValueObject\Reporter;
use App\Tests\Unit\Application\Inventory\InventoryUseCaseTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(NewDefectReportNotification::class)]
#[CoversClass(NewDraftInventorySheetNotification::class)]
final class NewDefectReportNotificationTest extends InventoryUseCaseTestCase
{
    public function testADefectReportOnAnEquipmentLeadsToTheReportAndIsSentByEmail(): void
    {
        $item = self::individual();
        $report = DefectReport::submit($item, null, 'Flat tyre', 'Rear left.', self::reporter());

        $payload = NewDefectReportNotification::fromDefectReport($report);

        self::assertSame($item->association, $payload->association());
        self::assertSame('notification.new_defect_report.title', $payload->titleKey());
        self::assertSame('notification.new_defect_report.description', $payload->descriptionKey());
        self::assertSame(['%title%' => 'Flat tyre', '%equipment%' => $item->name], $payload->parameters());
        self::assertSame('defect_report_show', $payload->actionRoute());
        self::assertSame(['id' => (string) $report->id], $payload->actionParams());
        self::assertTrue($payload->shouldSendEmail());
    }

    public function testADefectReportOnAUnitNamesTheUnit(): void
    {
        $item = self::pooled('M1');
        $report = DefectReport::submit($item, $item->units()[0], 'Torn strap', 'Torn.', self::reporter());

        $payload = NewDefectReportNotification::fromDefectReport($report);

        self::assertSame('notification.new_defect_report.description_unit', $payload->descriptionKey());
        self::assertSame('M1', $payload->parameters()['%unit%']);
    }

    public function testADraftSheetLeadsToItsSessionAndIsNotSentByEmail(): void
    {
        $item = self::quantity();
        $inventory = self::inventoryOf($item);
        $sheet = $inventory->recordSheet(null, 22, null, null, self::user($item));

        $payload = NewDraftInventorySheetNotification::fromSheet($inventory, $sheet);

        self::assertSame($item->association, $payload->association());
        self::assertSame('notification.new_draft_inventory_sheet.title', $payload->titleKey());
        self::assertSame('notification.new_draft_inventory_sheet.description', $payload->descriptionKey());
        self::assertSame(['%equipment%' => $item->name, '%author%' => 'Jane Doe'], $payload->parameters());
        self::assertSame('inventory_show', $payload->actionRoute());
        self::assertSame(['id' => (string) $item->id, 'inventoryId' => (string) $inventory->id], $payload->actionParams());
        self::assertFalse($payload->shouldSendEmail());
    }

    public function testADraftSheetOfAUnitNamesTheUnit(): void
    {
        $item = self::pooled('M1');
        $inventory = self::inventoryOf($item);
        $sheet = $inventory->recordSheet($item->units()[0], null, EquipmentState::InService, null, self::user($item));

        $payload = NewDraftInventorySheetNotification::fromSheet($inventory, $sheet);

        self::assertSame('notification.new_draft_inventory_sheet.description_unit', $payload->descriptionKey());
        self::assertSame('M1', $payload->parameters()['%unit%']);
    }

    private static function reporter(): Reporter
    {
        return new Reporter('Camille', 'Martin', new Email('camille@example.com'));
    }
}
