<?php
declare(strict_types=1);

namespace App\Tests\Functional\Infrastructure\Mcp;

use App\Application\AccessToken\IssuePersonalAccessToken;
use App\Domain\Model\Association;
use App\Domain\Model\Equipment;
use App\Domain\Model\ProcessingMode;
use App\Domain\Model\User;
use App\Domain\Repository\MaintenanceOperationRepository;
use App\Domain\Repository\MaintenanceRepository;
use App\Domain\ValueObject\Id\MaintenanceId;
use App\Infrastructure\DataFixtures\Factory\AssociationFactory;
use App\Infrastructure\DataFixtures\Factory\CategoryFactory;
use App\Infrastructure\DataFixtures\Factory\EquipmentFactory;
use App\Infrastructure\DataFixtures\Factory\MaintenanceFactory;
use App\Infrastructure\DataFixtures\Factory\MaintenanceOperationFactory;
use App\Infrastructure\DataFixtures\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * The maintenance tools of the MCP server, for the association admins (ADR 0021, ADR 0026).
 */
final class McpMaintenanceToolsTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use McpClientTrait;

    private EntityManagerInterface $em;
    private Association $association;
    private User $admin;
    private string $adminToken;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        // One kernel for the whole test, so that the requests run in the transaction of the test.
        $this->client->disableReboot();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();
        self::mockTime('2026-12-15 10:00:00');
        $this->association = AssociationFactory::createOne(['name' => 'Club de voile']);
        $this->admin = UserFactory::new()->associationAdmin()->create(['association' => $this->association, 'firstName' => 'Léa', 'lastName' => 'Martin']);
        $this->adminToken = self::getContainer()->get(IssuePersonalAccessToken::class)($this->admin, 'Chatbot', null)->secret;
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testListMaintenanceReturnsThePlannedOperationsAndTheMaintenances(): void
    {
        $boat = $this->boat('Newmatic');
        $other = $this->boat('Le semi');
        MaintenanceOperationFactory::createOne(['equipment' => $boat, 'name' => 'Bougies', 'date' => new \DateTimeImmutable('2027-01-15')]);
        MaintenanceOperationFactory::createOne(['equipment' => $boat, 'name' => 'Graissage direction', 'date' => new \DateTimeImmutable('2026-04-01'), 'note' => 'Graisse marine']);
        MaintenanceOperationFactory::createOne(['equipment' => $other, 'name' => 'Pompe à eau', 'date' => new \DateTimeImmutable('2026-12-20')]);
        MaintenanceFactory::createOne([
            'equipment' => $boat,
            'date' => new \DateTimeImmutable('2026-01-17'),
            'performerName' => 'Yohan',
            'operations' => [['Vidange moteur', null, 2800], ['Filtre à essence', 'Kit entretien 100h', 3630]],
        ]);
        MaintenanceFactory::createOne(['equipment' => $boat, 'date' => new \DateTimeImmutable('2026-02-14'), 'performer' => $this->admin, 'operations' => [['Filtre à huile', null, 1311]]]);

        $result = $this->callTool($this->adminToken, 'list_maintenance', ['equipmentId' => (string) $boat->id]);

        self::assertSame(['Graissage direction', 'Bougies'], self::column($result, 'plannedOperations', 'name'));
        self::assertSame(['2026-04-01', '2027-01-15'], self::column($result, 'plannedOperations', 'date'));
        self::assertSame([true, false], self::column($result, 'plannedOperations', 'overdue'));
        self::assertSame('Graisse marine', self::at($result, 'plannedOperations.0.note'));
        self::assertSame(['2026-02-14', '2026-01-17'], self::column($result, 'maintenances', 'date'));
        self::assertSame(['Léa Martin', 'Yohan'], self::column($result, 'maintenances', 'performer'));
        self::assertSame((string) $this->admin->id, self::at($result, 'maintenances.0.performerMemberId'));
        self::assertSame(['Vidange moteur', 'Filtre à essence'], self::column($result, 'maintenances.1.operations', 'name'));
        self::assertSame(6430, self::at($result, 'maintenances.1.totalCost'));
        self::assertSame(2, self::at($result, 'total'));

        $all = $this->callTool($this->adminToken, 'list_maintenance');
        self::assertSame(['Graissage direction', 'Pompe à eau', 'Bougies'], self::column($all, 'plannedOperations', 'name'));
    }

    public function testListMaintenanceReadsTheAssociationOfTheTokenOnly(): void
    {
        $other = EquipmentFactory::new()->individual()->create();
        MaintenanceOperationFactory::createOne(['equipment' => $other]);
        MaintenanceFactory::createOne(['equipment' => $other]);

        $result = $this->callTool($this->adminToken, 'list_maintenance');

        self::assertSame([], self::at($result, 'plannedOperations'));
        self::assertSame([], self::at($result, 'maintenances'));
        self::assertStringContainsString('not found', $this->callToolError($this->adminToken, 'list_maintenance', ['equipmentId' => (string) $other->id]));
    }

    public function testAnAdminPlansAnOperationOnAUnit(): void
    {
        $vests = $this->pooled();

        $result = $this->callTool($this->adminToken, 'plan_maintenance_operation', [
            'equipmentId' => (string) $vests->id,
            'unitLabel' => 'm4',
            'name' => ' Révision ',
            'date' => '2026-12-01',
            'note' => 'Commander le kit avant',
        ]);

        self::assertSame(
            ['Révision', '2026-12-01', true, 'Commander le kit avant', 'M4'],
            [self::at($result, 'plannedOperation.name'), self::at($result, 'plannedOperation.date'), self::at($result, 'plannedOperation.overdue'), self::at($result, 'plannedOperation.note'), self::at($result, 'plannedOperation.unitLabel')],
        );
        self::assertSame(['maintenance_operation.created'], $this->auditActions());
    }

    public function testPlanningRefusesAnInvalidDateAndAUnitOfAnIndividualEquipment(): void
    {
        $boat = $this->boat('Newmatic');

        self::assertStringContainsString('not a valid Y-m-d date', $this->callToolError($this->adminToken, 'plan_maintenance_operation', ['equipmentId' => (string) $boat->id, 'name' => 'Bougies', 'date' => '2026-02-30']));
        self::assertStringContainsString('Only a pooled equipment has units', $this->callToolError($this->adminToken, 'plan_maintenance_operation', ['equipmentId' => (string) $boat->id, 'unitLabel' => 'M4', 'name' => 'Bougies', 'date' => '2026-12-20']));
    }

    public function testAnAdminRecordsAMaintenanceWithPlannedAndExtraOperations(): void
    {
        $boat = $this->boat('Newmatic');
        $oil = MaintenanceOperationFactory::createOne(['equipment' => $boat, 'name' => 'Vidange moteur', 'date' => new \DateTimeImmutable('2027-01-15'), 'note' => 'Kit entretien 100h']);
        $plugs = MaintenanceOperationFactory::createOne(['equipment' => $boat, 'name' => 'Bougies', 'date' => new \DateTimeImmutable('2027-01-15')]);
        $pump = MaintenanceOperationFactory::createOne(['equipment' => $boat, 'name' => 'Pompe à eau', 'date' => new \DateTimeImmutable('2027-01-15')]);

        $result = $this->callTool($this->adminToken, 'record_maintenance', [
            'equipmentId' => (string) $boat->id,
            'date' => '2026-12-14',
            'comment' => 'Hivernage',
            'plannedOperations' => [['id' => (string) $oil->id, 'cost' => 2800], ['id' => (string) $plugs->id, 'remark' => 'DCPR6E', 'cost' => 1600]],
            'extraOperations' => [['name' => 'Anodes', 'cost' => 3000]],
        ]);

        self::assertSame('2026-12-14', self::at($result, 'maintenance.date'));
        self::assertSame('Léa Martin', self::at($result, 'maintenance.performer'));
        self::assertSame(['Vidange moteur', 'Bougies', 'Anodes'], self::column($result, 'maintenance.operations', 'name'));
        self::assertSame(['Kit entretien 100h', 'DCPR6E', null], self::column($result, 'maintenance.operations', 'remark'));
        self::assertSame(7400, self::at($result, 'maintenance.totalCost'));

        $maintenance = self::getContainer()->get(MaintenanceRepository::class)->get($this->association->id, new MaintenanceId(self::text($result, 'maintenance.id')));
        self::assertSame($this->admin->id->value->toRfc4122(), $maintenance->performer?->id->value->toRfc4122());
        self::assertSame(['2026-12-14', '2026-12-14', '2026-12-14'], array_map(static fn ($operation): string => $operation->date->format('Y-m-d'), $maintenance->operations()));
        self::assertSame([(string) $pump->id], array_map(static fn ($operation): string => (string) $operation->id, self::getContainer()->get(MaintenanceOperationRepository::class)->listPlanned($this->association->id)));
    }

    public function testRecordingTakesATypedPerformer(): void
    {
        $boat = $this->boat('Newmatic');

        $result = $this->callTool($this->adminToken, 'record_maintenance', [
            'equipmentId' => (string) $boat->id,
            'date' => '2026-12-15',
            'performerName' => 'Garage Marine 08',
            'extraOperations' => [['name' => 'Révision']],
        ]);

        self::assertSame('Garage Marine 08', self::at($result, 'maintenance.performer'));
        $maintenance = self::at($result, 'maintenance');
        self::assertIsArray($maintenance);
        self::assertArrayNotHasKey('performerMemberId', $maintenance);
    }

    public function testRecordingRefusesADateAfterTodayAndNoOperation(): void
    {
        $boat = $this->boat('Newmatic');

        self::assertSame('The date of a maintenance cannot be after today.', $this->callToolError($this->adminToken, 'record_maintenance', ['equipmentId' => (string) $boat->id, 'date' => '2026-12-16', 'extraOperations' => [['name' => 'Bougies']]]));
        self::assertSame('A maintenance needs at least one operation.', $this->callToolError($this->adminToken, 'record_maintenance', ['equipmentId' => (string) $boat->id, 'date' => '2026-12-15']));
        self::assertSame([], self::getContainer()->get(MaintenanceRepository::class)->listByEquipment($this->association->id, $boat->id));
    }

    public function testRecordingRefusesAPlannedOperationOfAnotherItem(): void
    {
        $boat = $this->boat('Newmatic');
        $operation = MaintenanceOperationFactory::createOne(['equipment' => $this->boat('Le semi')]);

        $error = $this->callToolError($this->adminToken, 'record_maintenance', ['equipmentId' => (string) $boat->id, 'date' => '2026-12-15', 'plannedOperations' => [['id' => (string) $operation->id]]]);

        self::assertSame('The operation targets another equipment or unit than the maintenance.', $error);
        self::assertTrue($operation->isPlanned());
    }

    private function boat(string $name): Equipment
    {
        $category = CategoryFactory::createOne(['association' => $this->association, 'processingMode' => ProcessingMode::Individual]);

        return EquipmentFactory::createOne(['category' => $category, 'name' => $name]);
    }

    private function pooled(): Equipment
    {
        $category = CategoryFactory::createOne(['association' => $this->association, 'processingMode' => ProcessingMode::Pooled]);

        return EquipmentFactory::createOne(['category' => $category, 'name' => 'Gilets M', 'unitLabels' => ['M4', 'M5']]);
    }

    /**
     * @return list<string>
     */
    private function auditActions(): array
    {
        /** @var list<string> $actions */
        $actions = $this->em->getConnection()->fetchFirstColumn(
            "SELECT action FROM audit_log WHERE association_id = ? AND action LIKE 'maintenance%' ORDER BY occurred_at, action",
            [(string) $this->association->id],
        );

        return $actions;
    }
}
