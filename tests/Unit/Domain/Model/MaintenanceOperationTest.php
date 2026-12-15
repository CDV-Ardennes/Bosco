<?php
declare(strict_types=1);

namespace App\Tests\Unit\Domain\Model;

use App\Domain\Exception\MaintenanceException;
use App\Domain\Model\Maintenance;
use App\Domain\Model\MaintenanceOperation;
use App\Domain\ValueObject\PerformedOperation;
use App\Domain\ValueObject\Performer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

#[CoversClass(MaintenanceOperation::class)]
final class MaintenanceOperationTest extends MaintenanceTestCase
{
    use ClockSensitiveTrait;

    public function testAPlannedOperationBelongsToNoMaintenance(): void
    {
        self::mockTime('2026-12-15 10:00:00');
        $boat = $this->boat();

        $operation = MaintenanceOperation::plan($boat, null, ' Vidange moteur ', new \DateTimeImmutable('2027-01-15 14:30'), ' Commander le kit avant ');

        self::assertTrue($operation->isPlanned());
        self::assertNull($operation->maintenance);
        self::assertSame($this->association, $operation->association);
        self::assertSame($boat, $operation->equipment);
        self::assertNull($operation->unit);
        self::assertSame('Vidange moteur', $operation->name);
        self::assertSame('2027-01-15 00:00:00', $operation->date->format('Y-m-d H:i:s'));
        self::assertSame('Commander le kit avant', $operation->remark);
        self::assertNull($operation->cost);
        self::assertEquals(new \DateTimeImmutable('2026-12-15 10:00:00'), $operation->createdAt);
    }

    public function testAnOperationTargetsAUnitOfAPooledEquipmentOnly(): void
    {
        $vests = $this->pooled('M4');
        $operation = MaintenanceOperation::plan($vests, $vests->unitByLabel('M4'), 'Révision', new \DateTimeImmutable('2027-01-15'));
        self::assertSame('M4', $operation->unit?->label);

        $other = $this->pooled('M5');
        $this->expectExceptionObject(MaintenanceException::unitNotAllowed());
        MaintenanceOperation::plan($vests, $other->unitByLabel('M5'), 'Révision', new \DateTimeImmutable('2027-01-15'));
    }

    #[TestWith([''])]
    #[TestWith(['   '])]
    public function testTheNameIsRequired(string $name): void
    {
        $this->expectException(MaintenanceException::class);

        MaintenanceOperation::plan($this->boat(), null, $name, new \DateTimeImmutable('2027-01-15'));
    }

    public function testTheNameHasAMaximumLength(): void
    {
        $this->expectException(MaintenanceException::class);

        MaintenanceOperation::plan($this->boat(), null, str_repeat('a', MaintenanceOperation::NAME_MAX_LENGTH + 1), new \DateTimeImmutable('2027-01-15'));
    }

    public function testAPlannedOperationIsOverdueTheDayAfterItsDate(): void
    {
        $operation = MaintenanceOperation::plan($this->boat(), null, 'Bougies', new \DateTimeImmutable('2026-12-14'));

        self::assertTrue($operation->isOverdue(new \DateTimeImmutable('2026-12-15 08:00')));
        self::assertFalse($operation->isOverdue(new \DateTimeImmutable('2026-12-14 23:00')));
        self::assertFalse($operation->isOverdue(new \DateTimeImmutable('2026-12-13')));
    }

    public function testAPlannedOperationIsRescheduled(): void
    {
        self::mockTime('2026-12-15 10:00:00');
        $operation = MaintenanceOperation::plan($this->boat(), null, 'Bougies', new \DateTimeImmutable('2027-01-15'), 'Note');
        self::mockTime('2026-12-16 10:00:00');

        $operation->reschedule('Bougies et filtre', new \DateTimeImmutable('2026-04-01'), '  ');

        self::assertSame(['Bougies et filtre', '2026-04-01', null], [$operation->name, $operation->date->format('Y-m-d'), $operation->remark]);
        self::assertEquals(new \DateTimeImmutable('2026-12-16 10:00:00'), $operation->updatedAt);
    }

    public function testADoneOperationIsNotRescheduledAndIsNeverOverdue(): void
    {
        self::mockTime('2026-12-15 10:00:00');
        $boat = $this->boat();
        $operation = MaintenanceOperation::plan($boat, null, 'Bougies', new \DateTimeImmutable('2026-01-01'));
        Maintenance::record($boat, null, new \DateTimeImmutable('2026-12-10'), Performer::named('Yohan'), null, [['operation' => $operation, 'remark' => null, 'cost' => null]], []);

        self::assertFalse($operation->isOverdue(new \DateTimeImmutable('2026-12-15')));
        $this->expectExceptionObject(MaintenanceException::operationNotPlanned());
        $operation->reschedule('Bougies', new \DateTimeImmutable('2027-01-15'), null);
    }

    public function testAnExtraOperationIsCreatedDoneInItsMaintenance(): void
    {
        self::mockTime('2026-12-15 10:00:00');
        $vests = $this->pooled('M4');
        $maintenance = Maintenance::record($vests, $vests->unitByLabel('M4'), new \DateTimeImmutable('2026-12-10'), Performer::named('Yohan'), null, [], [new PerformedOperation('Révision', 'RAS', 1500)]);

        $operation = $maintenance->operations()[0];

        self::assertFalse($operation->isPlanned());
        self::assertSame($maintenance, $operation->maintenance);
        self::assertSame('M4', $operation->unit?->label);
        self::assertSame(['Révision', 'RAS', 1500, '2026-12-10'], [$operation->name, $operation->remark, $operation->cost, $operation->date->format('Y-m-d')]);
    }
}
