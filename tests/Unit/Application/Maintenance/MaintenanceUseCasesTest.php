<?php
declare(strict_types=1);

namespace App\Tests\Unit\Application\Maintenance;

use App\Application\Maintenance\DeleteMaintenance;
use App\Application\Maintenance\DeletePlannedOperation;
use App\Application\Maintenance\PlanMaintenanceOperation;
use App\Application\Maintenance\RecordMaintenance;
use App\Application\Maintenance\UpdateMaintenance;
use App\Application\Maintenance\UpdatePlannedOperation;
use App\Domain\Exception\MaintenanceException;
use App\Domain\Model\Maintenance;
use App\Domain\Model\MaintenanceOperation;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\Repository\MaintenanceOperationRepository;
use App\Domain\Repository\MaintenanceRepository;
use App\Domain\ValueObject\PerformedOperation;
use App\Domain\ValueObject\Performer;
use App\Tests\Unit\Domain\Model\MaintenanceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

#[CoversClass(PlanMaintenanceOperation::class)]
#[CoversClass(UpdatePlannedOperation::class)]
#[CoversClass(DeletePlannedOperation::class)]
#[CoversClass(RecordMaintenance::class)]
#[CoversClass(UpdateMaintenance::class)]
#[CoversClass(DeleteMaintenance::class)]
final class MaintenanceUseCasesTest extends MaintenanceTestCase
{
    use ClockSensitiveTrait;

    protected function setUp(): void
    {
        parent::setUp();
        self::mockTime('2026-12-20 10:00:00');
    }

    public function testItPlansAnOperationOnAUnit(): void
    {
        $vests = $this->pooled('M4');
        $equipmentRepository = self::createStub(EquipmentRepository::class);
        $equipmentRepository->method('get')->willReturn($vests);
        $operationRepository = $this->createMock(MaintenanceOperationRepository::class);
        $operationRepository->expects($this->once())->method('save');

        $operation = new PlanMaintenanceOperation($equipmentRepository, $operationRepository)(
            $this->association->id,
            $vests->id,
            $vests->unitByLabel('M4')->id,
            'Révision',
            new \DateTimeImmutable('2027-01-15'),
            null,
        );

        self::assertSame(['Révision', 'M4'], [$operation->name, $operation->unit?->label]);
    }

    public function testItReschedulesAndDeletesAPlannedOperation(): void
    {
        $operation = MaintenanceOperation::plan($this->boat(), null, 'Bougies', new \DateTimeImmutable('2027-01-15'));
        $operationRepository = $this->createMock(MaintenanceOperationRepository::class);
        $operationRepository->method('get')->willReturn($operation);
        $operationRepository->expects($this->once())->method('save')->with($operation);
        $operationRepository->expects($this->once())->method('remove')->with($operation);

        new UpdatePlannedOperation($operationRepository)($this->association->id, $operation->id, 'Bougies DCPR6E', new \DateTimeImmutable('2027-02-01'), 'Note');
        new DeletePlannedOperation($operationRepository)($this->association->id, $operation->id);

        self::assertSame(['Bougies DCPR6E', '2027-02-01', 'Note'], [$operation->name, $operation->date->format('Y-m-d'), $operation->remark]);
    }

    public function testItDoesNotDeleteADoneOperation(): void
    {
        $boat = $this->boat();
        $operation = MaintenanceOperation::plan($boat, null, 'Bougies', new \DateTimeImmutable('2027-01-15'));
        Maintenance::record($boat, null, new \DateTimeImmutable('2026-12-20'), Performer::named('Yohan'), null, [['operation' => $operation, 'remark' => null, 'cost' => null]], []);
        $operationRepository = $this->createMock(MaintenanceOperationRepository::class);
        $operationRepository->method('get')->willReturn($operation);
        $operationRepository->expects($this->never())->method('remove');

        $this->expectExceptionObject(MaintenanceException::operationNotPlanned());

        new DeletePlannedOperation($operationRepository)($this->association->id, $operation->id);
    }

    public function testItRecordsAMaintenanceWithThePlannedOperationsByIdAndTheExtraOperations(): void
    {
        $boat = $this->boat();
        $planned = MaintenanceOperation::plan($boat, null, 'Vidange moteur', new \DateTimeImmutable('2027-01-15'), 'Kit');
        $equipmentRepository = self::createStub(EquipmentRepository::class);
        $equipmentRepository->method('get')->willReturn($boat);
        $operationRepository = self::createStub(MaintenanceOperationRepository::class);
        $operationRepository->method('get')->willReturn($planned);
        $maintenanceRepository = $this->createMock(MaintenanceRepository::class);
        $maintenanceRepository->expects($this->once())->method('save');

        $maintenance = new RecordMaintenance($equipmentRepository, $operationRepository, $maintenanceRepository)(
            $this->association->id,
            $boat->id,
            null,
            new \DateTimeImmutable('2026-12-19'),
            Performer::named('Yohan'),
            null,
            [(string) $planned->id => ['remark' => 'Kit', 'cost' => 2800]],
            [new PerformedOperation('Bougies', null, 1600)],
        );

        self::assertSame([$planned, 'Bougies'], [$maintenance->operations()[0], $maintenance->operations()[1]->name]);
        self::assertSame(4400, $maintenance->totalCost());
        self::assertSame('2026-12-19', $planned->date->format('Y-m-d'));
    }

    public function testItUpdatesAndDeletesAMaintenance(): void
    {
        $maintenance = Maintenance::record($this->boat(), null, new \DateTimeImmutable('2026-12-19'), Performer::named('Yohan'), null, [], [new PerformedOperation('Bougies')]);
        $maintenanceRepository = $this->createMock(MaintenanceRepository::class);
        $maintenanceRepository->method('get')->willReturn($maintenance);
        $maintenanceRepository->expects($this->once())->method('save')->with($maintenance);
        $maintenanceRepository->expects($this->once())->method('remove')->with($maintenance);

        new UpdateMaintenance($maintenanceRepository)($this->association->id, $maintenance->id, new \DateTimeImmutable('2026-12-18'), Performer::named('Garage'), 'RAS', [], [new PerformedOperation('Vidange')]);
        new DeleteMaintenance($maintenanceRepository)($this->association->id, $maintenance->id);

        self::assertSame(['2026-12-18', 'Garage', 'RAS'], [$maintenance->date->format('Y-m-d'), $maintenance->performerName, $maintenance->comment]);
        self::assertSame(['Vidange'], array_map(static fn (MaintenanceOperation $operation): string => $operation->name, $maintenance->operations()));
    }
}
