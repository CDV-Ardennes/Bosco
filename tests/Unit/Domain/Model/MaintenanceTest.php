<?php
declare(strict_types=1);

namespace App\Tests\Unit\Domain\Model;

use App\Domain\Exception\MaintenanceException;
use App\Domain\Model\Maintenance;
use App\Domain\Model\MaintenanceOperation;
use App\Domain\ValueObject\PerformedOperation;
use App\Domain\ValueObject\Performer;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

#[CoversClass(Maintenance::class)]
final class MaintenanceTest extends MaintenanceTestCase
{
    use ClockSensitiveTrait;

    protected function setUp(): void
    {
        parent::setUp();
        self::mockTime('2026-12-20 10:00:00');
    }

    public function testThePlannedOperationsJoinTheMaintenanceAndTakeItsDate(): void
    {
        $boat = $this->boat();
        $oil = MaintenanceOperation::plan($boat, null, 'Vidange moteur', new \DateTimeImmutable('2027-01-15'), 'Kit entretien 100h');
        $plugs = MaintenanceOperation::plan($boat, null, 'Bougies', new \DateTimeImmutable('2026-04-01'));
        $pump = MaintenanceOperation::plan($boat, null, 'Pompe à eau', new \DateTimeImmutable('2027-01-15'));

        $maintenance = Maintenance::record(
            $boat,
            null,
            new \DateTimeImmutable('2026-12-20 18:00'),
            Performer::named('Yohan'),
            ' Hivernage ',
            [['operation' => $oil, 'remark' => 'Kit entretien 100h', 'cost' => 2800], ['operation' => $plugs, 'remark' => null, 'cost' => 1600]],
            [new PerformedOperation('Anodes', null, 3000)],
        );

        self::assertSame('2026-12-20', $maintenance->date->format('Y-m-d'));
        self::assertSame('Hivernage', $maintenance->comment);
        self::assertSame($this->association, $maintenance->association);
        self::assertSame(['Vidange moteur', 'Bougies', 'Anodes'], array_map(static fn (MaintenanceOperation $operation): string => $operation->name, $maintenance->operations()));
        foreach ($maintenance->operations() as $operation) {
            self::assertSame($maintenance, $operation->maintenance);
            self::assertSame('2026-12-20', $operation->date->format('Y-m-d'));
        }
        self::assertSame(['Kit entretien 100h', 2800], [$oil->remark, $oil->cost]);
        self::assertTrue($pump->isPlanned());
        self::assertSame('2027-01-15', $pump->date->format('Y-m-d'));
    }

    public function testAMaintenanceNeedsAtLeastOneOperation(): void
    {
        $this->expectExceptionObject(MaintenanceException::noOperation());

        Maintenance::record($this->boat(), null, new \DateTimeImmutable('2026-12-20'), Performer::named('Yohan'), null, [], []);
    }

    public function testTheDateIsTodayOrBefore(): void
    {
        $maintenance = Maintenance::record($this->boat(), null, new \DateTimeImmutable('2026-12-20 23:59'), Performer::named('Yohan'), null, [], [new PerformedOperation('Bougies')]);
        self::assertSame('2026-12-20', $maintenance->date->format('Y-m-d'));

        $this->expectExceptionObject(MaintenanceException::dateInFuture());
        Maintenance::record($this->boat(), null, new \DateTimeImmutable('2026-12-21'), Performer::named('Yohan'), null, [], [new PerformedOperation('Bougies')]);
    }

    public function testAPlannedOperationOfAnotherItemChangesNothing(): void
    {
        $boat = $this->boat();
        $own = MaintenanceOperation::plan($boat, null, 'Bougies', new \DateTimeImmutable('2027-01-15'));
        $other = MaintenanceOperation::plan($this->boat('Le semi'), null, 'Vidange moteur', new \DateTimeImmutable('2027-01-15'));

        try {
            Maintenance::record($boat, null, new \DateTimeImmutable('2026-12-20'), Performer::named('Yohan'), null, [
                ['operation' => $own, 'remark' => null, 'cost' => null],
                ['operation' => $other, 'remark' => null, 'cost' => null],
            ], []);
            self::fail('MaintenanceException was not thrown');
        } catch (MaintenanceException $e) {
            self::assertEquals(MaintenanceException::operationOfAnotherItem(), $e);
        }

        self::assertTrue($own->isPlanned());
        self::assertSame('2027-01-15', $own->date->format('Y-m-d'));
    }

    public function testAnOperationOfTheEquipmentDoesNotJoinAMaintenanceOfAUnit(): void
    {
        $vests = $this->pooled('M4');
        $operation = MaintenanceOperation::plan($vests, null, 'Révision', new \DateTimeImmutable('2027-01-15'));

        $this->expectExceptionObject(MaintenanceException::operationOfAnotherItem());

        Maintenance::record($vests, $vests->unitByLabel('M4'), new \DateTimeImmutable('2026-12-20'), Performer::named('Yohan'), null, [['operation' => $operation, 'remark' => null, 'cost' => null]], []);
    }

    public function testADoneOperationDoesNotJoinAnotherMaintenance(): void
    {
        $boat = $this->boat();
        $operation = MaintenanceOperation::plan($boat, null, 'Bougies', new \DateTimeImmutable('2027-01-15'));
        Maintenance::record($boat, null, new \DateTimeImmutable('2026-12-19'), Performer::named('Yohan'), null, [['operation' => $operation, 'remark' => null, 'cost' => null]], []);

        $this->expectExceptionObject(MaintenanceException::operationNotPlanned());

        Maintenance::record($boat, null, new \DateTimeImmutable('2026-12-20'), Performer::named('Yohan'), null, [['operation' => $operation, 'remark' => null, 'cost' => null]], []);
    }

    public function testANegativeCostIsRefusedBeforeAnOperationChanges(): void
    {
        $boat = $this->boat();
        $first = MaintenanceOperation::plan($boat, null, 'Bougies', new \DateTimeImmutable('2027-01-15'));
        $second = MaintenanceOperation::plan($boat, null, 'Vidange', new \DateTimeImmutable('2027-01-15'));

        try {
            Maintenance::record($boat, null, new \DateTimeImmutable('2026-12-20'), Performer::named('Yohan'), null, [
                ['operation' => $first, 'remark' => null, 'cost' => 100],
                ['operation' => $second, 'remark' => null, 'cost' => -1],
            ], []);
            self::fail('MaintenanceException was not thrown');
        } catch (MaintenanceException $e) {
            self::assertEquals(MaintenanceException::negativeCost(), $e);
        }

        self::assertTrue($first->isPlanned());
    }

    public function testThePerformerIsAMemberOfTheAssociationOrATypedName(): void
    {
        $member = $this->member();
        $maintenance = Maintenance::record($this->boat(), null, new \DateTimeImmutable('2026-12-20'), Performer::member($member), null, [], [new PerformedOperation('Bougies')]);
        self::assertSame([$member, null], [$maintenance->performer, $maintenance->performerName]);

        $maintenance = Maintenance::record($this->boat(), null, new \DateTimeImmutable('2026-12-20'), Performer::named(' Garage Marine 08 '), null, [], [new PerformedOperation('Bougies')]);
        self::assertSame([null, 'Garage Marine 08'], [$maintenance->performer, $maintenance->performerName]);

        $this->expectExceptionObject(MaintenanceException::performerOfAnotherAssociation());
        Maintenance::record($this->boat(), null, new \DateTimeImmutable('2026-12-20'), Performer::member($this->member(self::association())), null, [], [new PerformedOperation('Bougies')]);
    }

    public function testTheTotalCostIsTheSumOfTheCostsOfTheOperations(): void
    {
        $maintenance = Maintenance::record($this->boat(), null, new \DateTimeImmutable('2026-12-20'), Performer::named('Yohan'), null, [], [
            new PerformedOperation('Vidange moteur', null, 2800),
            new PerformedOperation('Graissage', null, null),
            new PerformedOperation('Vidange embase', null, 1594),
        ]);

        self::assertSame(4394, $maintenance->totalCost());
    }

    public function testRevisingChangesTheMaintenanceAndMovesItsOperations(): void
    {
        $boat = $this->boat();
        $planned = MaintenanceOperation::plan($boat, null, 'Bougies', new \DateTimeImmutable('2027-01-15'));
        $maintenance = Maintenance::record($boat, null, new \DateTimeImmutable('2026-12-10'), Performer::named('Yohan'), null, [['operation' => $planned, 'remark' => null, 'cost' => 1600]], [
            new PerformedOperation('Vidange moteur', null, 2800),
            new PerformedOperation('Graissage'),
        ]);
        [, $oil, $grease] = $maintenance->operations();
        $member = $this->member();
        self::mockTime('2026-12-21 10:00:00');

        $maintenance->revise(
            new \DateTimeImmutable('2026-12-12'),
            Performer::member($member),
            'Fait au club',
            [(string) $planned->id => new PerformedOperation('Bougies DCPR6E', 'Jeu de 2', 1800), (string) $oil->id => new PerformedOperation('Vidange moteur', null, 2800)],
            [new PerformedOperation('Anodes', null, 3000)],
        );

        self::assertSame('2026-12-12', $maintenance->date->format('Y-m-d'));
        self::assertSame([$member, null, 'Fait au club'], [$maintenance->performer, $maintenance->performerName, $maintenance->comment]);
        self::assertSame(['Bougies DCPR6E', 'Vidange moteur', 'Anodes'], array_map(static fn (MaintenanceOperation $operation): string => $operation->name, $maintenance->operations()));
        self::assertSame(['2026-12-12', '2026-12-12', '2026-12-12'], array_map(static fn (MaintenanceOperation $operation): string => $operation->date->format('Y-m-d'), $maintenance->operations()));
        self::assertSame(['Jeu de 2', 1800], [$planned->remark, $planned->cost]);
        self::assertNotContains($grease, $maintenance->operations());
        self::assertSame(7600, $maintenance->totalCost());
        self::assertEquals(new \DateTimeImmutable('2026-12-21 10:00:00'), $maintenance->updatedAt);
    }

    public function testRevisingKeepsAtLeastOneOperation(): void
    {
        $maintenance = Maintenance::record($this->boat(), null, new \DateTimeImmutable('2026-12-10'), Performer::named('Yohan'), null, [], [new PerformedOperation('Bougies')]);

        $this->expectExceptionObject(MaintenanceException::noOperation());

        $maintenance->revise(new \DateTimeImmutable('2026-12-10'), Performer::named('Yohan'), null, [], []);
    }

    public function testRevisingRefusesAnOperationOfAnotherMaintenanceAndAFutureDate(): void
    {
        $maintenance = Maintenance::record($this->boat(), null, new \DateTimeImmutable('2026-12-10'), Performer::named('Yohan'), null, [], [new PerformedOperation('Bougies')]);
        $other = MaintenanceOperation::plan($this->boat(), null, 'Vidange', new \DateTimeImmutable('2027-01-15'));
        $own = (string) $maintenance->operations()[0]->id;

        try {
            $maintenance->revise(new \DateTimeImmutable('2026-12-10'), Performer::named('Yohan'), null, [(string) $other->id => new PerformedOperation('Vidange')], []);
            self::fail('MaintenanceException was not thrown');
        } catch (MaintenanceException $e) {
            self::assertEquals(MaintenanceException::operationNotInMaintenance($other->id), $e);
        }

        try {
            $maintenance->revise(new \DateTimeImmutable('2026-12-21'), Performer::named('Garage'), null, [$own => new PerformedOperation('Bougies')], []);
            self::fail('MaintenanceException was not thrown');
        } catch (MaintenanceException $e) {
            self::assertEquals(MaintenanceException::dateInFuture(), $e);
        }
        self::assertSame(['2026-12-10', 'Yohan'], [$maintenance->date->format('Y-m-d'), $maintenance->performerName]);
    }
}
