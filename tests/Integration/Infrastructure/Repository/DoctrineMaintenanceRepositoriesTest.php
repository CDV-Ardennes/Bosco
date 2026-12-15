<?php
declare(strict_types=1);

namespace App\Tests\Integration\Infrastructure\Repository;

use App\Domain\Exception\MaintenanceException;
use App\Domain\Model\Association;
use App\Domain\Model\Equipment;
use App\Domain\Model\EquipmentState;
use App\Domain\Model\Maintenance;
use App\Domain\Model\MaintenanceOperation;
use App\Domain\Model\ProcessingMode;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\Repository\MaintenanceOperationRepository;
use App\Domain\Repository\MaintenanceRepository;
use App\Domain\ValueObject\Id\MaintenanceId;
use App\Domain\ValueObject\Id\MaintenanceOperationId;
use App\Domain\ValueObject\PerformedOperation;
use App\Domain\ValueObject\Performer;
use App\Infrastructure\DataFixtures\Factory\AssociationFactory;
use App\Infrastructure\DataFixtures\Factory\CategoryFactory;
use App\Infrastructure\DataFixtures\Factory\EquipmentFactory;
use App\Infrastructure\DataFixtures\Factory\MaintenanceFactory;
use App\Infrastructure\DataFixtures\Factory\MaintenanceOperationFactory;
use App\Infrastructure\DataFixtures\Factory\UserFactory;
use App\Infrastructure\Repository\DoctrineMaintenanceOperationRepository;
use App\Infrastructure\Repository\DoctrineMaintenanceRepository;
use Doctrine\ORM\EntityManagerInterface;
use Finite\StateMachine;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

#[CoversClass(DoctrineMaintenanceOperationRepository::class)]
#[CoversClass(DoctrineMaintenanceRepository::class)]
final class DoctrineMaintenanceRepositoriesTest extends KernelTestCase
{
    use ClockSensitiveTrait;

    private MaintenanceOperationRepository $operationRepository;
    private MaintenanceRepository $maintenanceRepository;
    private EntityManagerInterface $em;
    private Association $association;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->operationRepository = self::getContainer()->get(MaintenanceOperationRepository::class);
        $this->maintenanceRepository = self::getContainer()->get(MaintenanceRepository::class);
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();
        // The columns store whole seconds.
        self::mockTime('2026-12-15 10:00:00');
        $this->association = AssociationFactory::createOne();
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testItRoundTripsAMaintenanceWithItsOperations(): void
    {
        $vests = $this->pooled('M4');
        $unit = $vests->unitByLabel('M4');
        $member = UserFactory::createOne(['association' => $this->association]);
        $planned = MaintenanceOperationFactory::createOne(['equipment' => $vests, 'unit' => $unit, 'name' => 'Révision', 'note' => 'Kit']);
        $maintenance = Maintenance::record($vests, $unit, new \DateTimeImmutable('2026-12-14'), Performer::member($member), 'RAS', [['operation' => $planned, 'remark' => 'Kit', 'cost' => 1500]], [new PerformedOperation('Sangle', null, 500)]);
        $this->maintenanceRepository->save($maintenance);
        $this->em->clear();

        $loaded = $this->maintenanceRepository->get($this->association->id, new MaintenanceId((string) $maintenance->id));

        self::assertNotSame($maintenance, $loaded);
        self::assertSame(['2026-12-14', 'RAS', (string) $member->id, null], [$loaded->date->format('Y-m-d'), $loaded->comment, (string) $loaded->performer?->id, $loaded->performerName]);
        self::assertSame('M4', $loaded->unit?->label);
        self::assertSame(['Révision', 'Sangle'], array_map(static fn (MaintenanceOperation $operation): string => $operation->name, $loaded->operations()));
        self::assertSame((string) $planned->id, (string) $loaded->operations()[0]->id);
        self::assertSame(2000, $loaded->totalCost());
    }

    public function testItReadsTheRecordsOfTheAssociationOnly(): void
    {
        $operation = MaintenanceOperationFactory::createOne();
        $maintenance = MaintenanceFactory::createOne();

        try {
            $this->operationRepository->get($this->association->id, new MaintenanceOperationId((string) $operation->id));
            self::fail('MaintenanceException was not thrown');
        } catch (MaintenanceException) {
        }
        $this->expectException(MaintenanceException::class);
        $this->maintenanceRepository->get($this->association->id, new MaintenanceId((string) $maintenance->id));
    }

    public function testItListsThePlannedOperationsByDate(): void
    {
        $boat = $this->boat('Newmatic');
        $vests = $this->pooled('M4');
        MaintenanceOperationFactory::createOne(['equipment' => $boat, 'name' => 'Bougies', 'date' => new \DateTimeImmutable('2027-01-15')]);
        MaintenanceOperationFactory::createOne(['equipment' => $boat, 'name' => 'Graissage', 'date' => new \DateTimeImmutable('2026-04-01')]);
        MaintenanceOperationFactory::createOne(['equipment' => $vests, 'name' => 'Révision des gilets', 'date' => new \DateTimeImmutable('2026-12-20')]);
        MaintenanceOperationFactory::createOne(['equipment' => $vests, 'unit' => $vests->unitByLabel('M4'), 'name' => 'Sangle M4', 'date' => new \DateTimeImmutable('2026-12-18')]);
        MaintenanceFactory::createOne(['equipment' => $boat, 'operations' => [['Vidange', null, 2800]]]);
        MaintenanceOperationFactory::createOne(['name' => 'Autre association']);

        self::assertSame(['Graissage', 'Sangle M4', 'Révision des gilets', 'Bougies'], self::names($this->operationRepository->listPlanned($this->association->id)));
        self::assertSame(['Sangle M4', 'Révision des gilets'], self::names($this->operationRepository->listPlanned($this->association->id, $vests->id)));
        self::assertSame(['Révision des gilets'], self::names($this->operationRepository->listPlannedForItem($this->association->id, $vests->id, null)));
        self::assertSame(['Sangle M4'], self::names($this->operationRepository->listPlannedForItem($this->association->id, $vests->id, $vests->unitByLabel('M4')->id)));
        self::assertSame(['Graissage', 'Sangle M4'], self::names($this->operationRepository->listNextPlanned($this->association->id, 2)));
        self::assertSame(['Bougies', 'Graissage', 'Révision des gilets', 'Sangle M4', 'Vidange'], $this->operationRepository->listNames($this->association->id));
    }

    public function testTheNextAndTheLatestOperationsLeaveOutTheDecommissionedItems(): void
    {
        $boat = $this->boat('Newmatic');
        $retired = $this->boat('Vieux zodiac');
        $vests = $this->pooled('M4', 'M5');
        MaintenanceOperationFactory::createOne(['equipment' => $boat, 'name' => 'Bateau', 'date' => new \DateTimeImmutable('2027-01-15')]);
        MaintenanceOperationFactory::createOne(['equipment' => $retired, 'name' => 'Réformé', 'date' => new \DateTimeImmutable('2027-01-15')]);
        MaintenanceOperationFactory::createOne(['equipment' => $vests, 'name' => 'Gilets', 'date' => new \DateTimeImmutable('2027-01-15')]);
        MaintenanceOperationFactory::createOne(['equipment' => $vests, 'unit' => $vests->unitByLabel('M4'), 'name' => 'M4', 'date' => new \DateTimeImmutable('2027-01-15')]);
        MaintenanceOperationFactory::createOne(['equipment' => $vests, 'unit' => $vests->unitByLabel('M5'), 'name' => 'M5 réformée', 'date' => new \DateTimeImmutable('2027-01-15')]);
        MaintenanceFactory::createOne(['equipment' => $boat, 'date' => new \DateTimeImmutable('2026-01-17'), 'operations' => [['Vidange', null, 2800], ['Bougies', null, 1600]]]);
        MaintenanceFactory::createOne(['equipment' => $retired, 'date' => new \DateTimeImmutable('2026-12-01'), 'operations' => [['Réformé fait', null, null]]]);
        MaintenanceFactory::createOne(['equipment' => $vests, 'unit' => $vests->unitByLabel('M4'), 'date' => new \DateTimeImmutable('2026-02-14'), 'operations' => [['Sangle', null, null]]]);
        $stateMachine = self::getContainer()->get(StateMachine::class);
        $retired->applyTransition($stateMachine, EquipmentState::DECOMMISSION);
        $vests->applyUnitTransition($stateMachine, $vests->unitByLabel('M5')->id, EquipmentState::DECOMMISSION);
        $equipmentRepository = self::getContainer()->get(EquipmentRepository::class);
        $equipmentRepository->save($retired);
        $equipmentRepository->save($vests);

        self::assertEqualsCanonicalizing(['Bateau', 'Gilets', 'M4'], self::names($this->operationRepository->listNextPlanned($this->association->id, 10)));
        self::assertSame(['Sangle', 'Bougies', 'Vidange'], self::names($this->operationRepository->listLatestDone($this->association->id, 10)));
        self::assertSame(['Sangle', 'Bougies'], self::names($this->operationRepository->listLatestDone($this->association->id, 2)));
        // The equipment page and MCP keep the decommissioned items.
        self::assertCount(5, $this->operationRepository->listPlanned($this->association->id));
    }

    public function testItListsAndPaginatesTheMaintenancesTheLatestFirst(): void
    {
        $boat = $this->boat('Newmatic');
        $other = $this->boat('Le semi');
        foreach (['2026-01-17', '2026-02-14', '2025-07-26'] as $date) {
            MaintenanceFactory::createOne(['equipment' => $boat, 'date' => new \DateTimeImmutable($date), 'operations' => [['A', null, 100], ['B', null, 200]]]);
        }
        MaintenanceFactory::createOne(['equipment' => $other, 'date' => new \DateTimeImmutable('2026-03-01')]);
        MaintenanceFactory::createOne(['date' => new \DateTimeImmutable('2026-03-02')]);
        $this->em->clear();

        $dates = static function (iterable $maintenances): array {
            $dates = [];
            foreach ($maintenances as $maintenance) {
                \assert($maintenance instanceof Maintenance);
                $dates[] = $maintenance->date->format('Y-m-d');
            }

            return $dates;
        };
        self::assertSame(['2026-02-14', '2026-01-17', '2025-07-26'], $dates($this->maintenanceRepository->listByEquipment($this->association->id, $boat->id)));
        self::assertCount(2, $this->maintenanceRepository->listByEquipment($this->association->id, $boat->id)[0]->operations());

        $page = $this->maintenanceRepository->paginate($this->association->id, null, 1, 2);
        self::assertSame(4, $page->getNbResults());
        self::assertSame(['2026-03-01', '2026-02-14'], $dates($page->getCurrentPageResults()));
        self::assertSame(['2026-01-17', '2025-07-26'], $dates($this->maintenanceRepository->paginate($this->association->id, null, 2, 2)->getCurrentPageResults()));
        self::assertSame(3, $this->maintenanceRepository->paginate($this->association->id, $boat->id, 1, 25)->getNbResults());
    }

    public function testItListsTheLatestMaintenancesOfEachEquipment(): void
    {
        $boat = $this->boat('Newmatic');
        $retired = $this->boat('Vieux zodiac');
        $vests = $this->pooled('M4', 'M5');
        foreach (['2026-01-17', '2026-02-14', '2025-07-26', '2026-03-01'] as $date) {
            MaintenanceFactory::createOne(['equipment' => $boat, 'date' => new \DateTimeImmutable($date), 'operations' => [['A', null, 100], ['B', null, 200]]]);
        }
        MaintenanceFactory::createOne(['equipment' => $retired, 'date' => new \DateTimeImmutable('2026-03-01')]);
        MaintenanceFactory::createOne(['equipment' => $vests, 'date' => new \DateTimeImmutable('2026-01-01')]);
        MaintenanceFactory::createOne(['equipment' => $vests, 'unit' => $vests->unitByLabel('M4'), 'date' => new \DateTimeImmutable('2026-02-01')]);
        MaintenanceFactory::createOne(['equipment' => $vests, 'unit' => $vests->unitByLabel('M5'), 'date' => new \DateTimeImmutable('2026-03-01')]);
        MaintenanceFactory::createOne(['date' => new \DateTimeImmutable('2026-03-02')]);
        $stateMachine = self::getContainer()->get(StateMachine::class);
        $retired->applyTransition($stateMachine, EquipmentState::DECOMMISSION);
        $vests->applyUnitTransition($stateMachine, $vests->unitByLabel('M5')->id, EquipmentState::DECOMMISSION);
        $equipmentRepository = self::getContainer()->get(EquipmentRepository::class);
        $equipmentRepository->save($retired);
        $equipmentRepository->save($vests);
        $this->em->clear();

        $maintenances = $this->maintenanceRepository->listLatestByEquipment($this->association->id, 3);

        // The fourth maintenance of the boat, the decommissioned boat and unit, and the other association are left out.
        self::assertSame(
            [['Newmatic', null, '2026-03-01'], ['Newmatic', null, '2026-02-14'], ['Gilets M', 'M4', '2026-02-01'], ['Newmatic', null, '2026-01-17'], ['Gilets M', null, '2026-01-01']],
            array_map(static fn (Maintenance $maintenance): array => [$maintenance->equipment->name, $maintenance->unit?->label, $maintenance->date->format('Y-m-d')], $maintenances),
        );
        self::assertCount(2, $maintenances[0]->operations());
        self::assertSame([], $this->maintenanceRepository->listLatestByEquipment(AssociationFactory::createOne()->id, 3));
    }

    public function testRemovingAMaintenanceRemovesItsOperations(): void
    {
        $boat = $this->boat('Newmatic');
        $planned = MaintenanceOperationFactory::createOne(['equipment' => $boat]);
        $maintenance = MaintenanceFactory::createOne(['equipment' => $boat, 'plannedOperations' => [$planned]]);

        $this->maintenanceRepository->remove($maintenance);

        self::assertSame(0, $this->em->getConnection()->fetchOne('SELECT COUNT(*)::int FROM maintenance_operation WHERE equipment_id = ?', [(string) $boat->id]));
    }

    private function boat(string $name): Equipment
    {
        $category = CategoryFactory::createOne(['association' => $this->association, 'processingMode' => ProcessingMode::Individual]);

        return EquipmentFactory::createOne(['category' => $category, 'name' => $name]);
    }

    private function pooled(string ...$labels): Equipment
    {
        $category = CategoryFactory::createOne(['association' => $this->association, 'processingMode' => ProcessingMode::Pooled]);

        return EquipmentFactory::createOne(['category' => $category, 'name' => 'Gilets M', 'unitLabels' => $labels]);
    }

    /**
     * @param list<MaintenanceOperation> $operations
     *
     * @return list<string>
     */
    private static function names(array $operations): array
    {
        return array_map(static fn (MaintenanceOperation $operation): string => $operation->name, $operations);
    }
}
