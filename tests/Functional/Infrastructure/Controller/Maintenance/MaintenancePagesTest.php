<?php
declare(strict_types=1);

namespace App\Tests\Functional\Infrastructure\Controller\Maintenance;

use App\Domain\Model\Association;
use App\Domain\Model\Equipment;
use App\Domain\Model\EquipmentState;
use App\Domain\Model\ProcessingMode;
use App\Domain\Repository\EquipmentRepository;
use App\Infrastructure\DataFixtures\Factory\AssociationFactory;
use App\Infrastructure\DataFixtures\Factory\CategoryFactory;
use App\Infrastructure\DataFixtures\Factory\EquipmentFactory;
use App\Infrastructure\DataFixtures\Factory\MaintenanceFactory;
use App\Infrastructure\DataFixtures\Factory\MaintenanceOperationFactory;
use App\Infrastructure\DataFixtures\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Finite\StateMachine;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The maintenance page, the history, the block of the dashboard and the section of the equipment page (ADR 0026).
 */
final class MaintenancePagesTest extends WebTestCase
{
    use ClockSensitiveTrait;

    private const string SLUG = '/club-de-voile';

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private Association $association;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        // One kernel for the whole test, so that the requests run in the transaction of the test.
        $this->client->disableReboot();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();
        self::mockTime('2026-12-15 10:00:00');
        $this->association = AssociationFactory::createOne(['name' => 'Club de voile']);
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testTheMaintenancePageShowsTheTenNearestPlannedAndTheTenLatestDoneOperations(): void
    {
        $this->logInAdmin();
        $boat = $this->boat('Newmatic');
        for ($day = 1; $day <= 12; ++$day) {
            MaintenanceOperationFactory::createOne(['equipment' => $boat, 'name' => 'Planifiée '.$day, 'date' => new \DateTimeImmutable(\sprintf('2026-12-%02d', $day + 10))]);
        }
        for ($day = 1; $day <= 11; ++$day) {
            MaintenanceFactory::createOne(['equipment' => $boat, 'date' => new \DateTimeImmutable(\sprintf('2026-11-%02d', $day)), 'performerName' => 'Yohan', 'operations' => [['Faite '.$day, null, 1000]]]);
        }

        $crawler = $this->client->request('GET', self::SLUG.'/maintenance');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h1', 'Maintenance');
        $planned = $crawler->filter('#planned-title + ul li');
        self::assertSame(['Planifiée 1', 'Planifiée 2', 'Planifiée 3', 'Planifiée 4', 'Planifiée 5', 'Planifiée 6', 'Planifiée 7', 'Planifiée 8', 'Planifiée 9', 'Planifiée 10'], $planned->filter('.results__name')->each(static fn (Crawler $name): string => $name->text()));
        // Planned before today: overdue, in the warning colour.
        self::assertCount(4, $planned->filter('.overdue'));
        self::assertCount(4, $planned->filter('.results__value--overdue'));
        $done = $crawler->filter('#done-title + ul li');
        self::assertSame(['Faite 11', 'Faite 10', 'Faite 9', 'Faite 8', 'Faite 7', 'Faite 6', 'Faite 5', 'Faite 4', 'Faite 3', 'Faite 2'], $done->filter('.results__name')->each(static fn (Crawler $name): string => $name->text()));
        self::assertStringContainsString('Newmatic · Yohan · 10,00', $done->first()->filter('.results__detail')->text());
        self::assertSelectorExists('a[href="'.self::SLUG.'/maintenance/historique"]');
    }

    public function testTheMaintenancePageAndTheDashboardLeaveOutTheDecommissionedItems(): void
    {
        $this->logInAdmin();
        $boat = $this->boat('Newmatic');
        $retired = $this->boat('Vieux zodiac');
        MaintenanceOperationFactory::createOne(['equipment' => $boat, 'name' => 'Bougies']);
        MaintenanceOperationFactory::createOne(['equipment' => $retired, 'name' => 'Réformé']);
        MaintenanceFactory::createOne(['equipment' => $retired, 'operations' => [['Réformé fait', null, null]]]);
        $retired->applyTransition(self::getContainer()->get(StateMachine::class), EquipmentState::DECOMMISSION);
        self::getContainer()->get(EquipmentRepository::class)->save($retired);

        $this->client->request('GET', self::SLUG.'/maintenance');
        self::assertSelectorTextContains('#planned-title + ul', 'Bougies');
        self::assertSelectorTextNotContains('#planned-title + ul', 'Réformé');
        self::assertSelectorTextContains('#done-title + p.empty', 'Aucune opération réalisée.');

        $this->client->request('GET', self::SLUG.'/tableau-de-bord');
        self::assertSelectorTextNotContains('#maintenance-title + ul', 'Réformé');

        // The equipment page and the history keep them.
        $this->client->request('GET', self::SLUG.'/materiel/'.$retired->id);
        self::assertSelectorTextContains('#maintenance-planned-title + table', 'Réformé');
        $this->client->request('GET', self::SLUG.'/maintenance/historique');
        self::assertSelectorTextContains('table.maintenances', 'Réformé fait');
    }

    public function testTheHistoryShowsEveryMaintenanceTheLatestFirst25PerPage(): void
    {
        $this->logInAdmin();
        $vests = $this->pooled('M4');
        for ($day = 1; $day <= 26; ++$day) {
            MaintenanceFactory::createOne(['equipment' => $vests, 'date' => new \DateTimeImmutable(\sprintf('2026-11-%02d', $day)), 'operations' => [['A', null, 1000], ['B', 'Remarque', 550]]]);
        }
        MaintenanceFactory::createOne(['equipment' => $vests, 'unit' => $vests->unitByLabel('M4'), 'date' => new \DateTimeImmutable('2026-12-01'), 'operations' => [['Sangle', null, null]]]);
        MaintenanceFactory::createOne(['date' => new \DateTimeImmutable('2026-12-02')]);

        $crawler = $this->client->request('GET', self::SLUG.'/maintenance/historique');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.page-header__context', '27 maintenances');
        $rows = $crawler->filter('table.maintenances tbody tr');
        self::assertCount(25, $rows);
        self::assertSame(['01/12/2026', 'Gilets M · Unité M4'], [$rows->first()->filter('td')->eq(0)->text(), $rows->first()->filter('td')->eq(1)->text()]);
        self::assertStringContainsString('15,50', $rows->eq(1)->filter('td')->eq(4)->text());
        $this->client->request('GET', self::SLUG.'/maintenance/historique?page=2');
        self::assertCount(2, $this->client->getCrawler()->filter('table.maintenances tbody tr'));
        $this->client->request('GET', self::SLUG.'/maintenance/historique?page=3');
        self::assertResponseStatusCodeSame(404);
    }

    public function testTheDashboardShowsTheFiveNearestPlannedOperationsToTheAdmins(): void
    {
        $boat = $this->boat('Newmatic');
        for ($day = 1; $day <= 6; ++$day) {
            MaintenanceOperationFactory::createOne(['equipment' => $boat, 'name' => 'Opération '.$day, 'date' => new \DateTimeImmutable(\sprintf('2026-12-%02d', $day + 12))]);
        }

        $this->logInAdmin();
        $crawler = $this->client->request('GET', self::SLUG.'/tableau-de-bord');
        self::assertSame(['Opération 1', 'Opération 2', 'Opération 3', 'Opération 4', 'Opération 5'], $crawler->filter('#maintenance-title + ul .results__name')->each(static fn (Crawler $name): string => $name->text()));
        self::assertCount(2, $crawler->filter('#maintenance-title + ul .overdue'));
        self::assertSelectorExists('#maintenance-title ~ .actions a[href="'.self::SLUG.'/maintenance"]');

        $this->logInMember();
        $this->client->request('GET', self::SLUG.'/tableau-de-bord');
        self::assertSelectorNotExists('#maintenance-title');
    }

    public function testTheEquipmentPageShowsTheMaintenanceOfTheEquipmentAndItsUnitsToTheAdmins(): void
    {
        $vests = $this->pooled('M4');
        MaintenanceOperationFactory::createOne(['equipment' => $vests, 'name' => 'Révision', 'date' => new \DateTimeImmutable('2027-01-15'), 'note' => 'Kit']);
        MaintenanceOperationFactory::createOne(['equipment' => $vests, 'unit' => $vests->unitByLabel('M4'), 'name' => 'Sangle', 'date' => new \DateTimeImmutable('2026-12-01')]);
        MaintenanceFactory::createOne(['equipment' => $vests, 'date' => new \DateTimeImmutable('2025-07-26'), 'performerName' => 'Yohan', 'operations' => [['Bougies', 'Vidange à faire', 1600], ['Graissage', null, 0]]]);
        MaintenanceFactory::createOne(['equipment' => $vests, 'unit' => $vests->unitByLabel('M4'), 'date' => new \DateTimeImmutable('2026-01-17'), 'performerName' => 'Garage', 'operations' => [['Vidange', null, 2800], ['Filtre', 'Kit', 3630]]]);
        MaintenanceFactory::createOne(['equipment' => $vests, 'date' => new \DateTimeImmutable('2026-02-14'), 'performerName' => 'Yohan', 'operations' => [['Filtre à huile', null, 1311]]]);

        $this->logInAdmin();
        $crawler = $this->client->request('GET', self::SLUG.'/materiel/'.$vests->id);

        self::assertSame(
            [['01/12/2026 En retard', 'Sangle', 'M4', ''], ['15/01/2027', 'Révision', 'Tout le matériel', 'Kit']],
            $crawler->filter('#maintenance-planned-title + table tbody tr')->each(static fn (Crawler $row): array => \array_slice($row->filter('td')->each(static fn (Crawler $cell): string => $cell->text()), 0, 4)),
        );
        self::assertSame(['14/02/2026', '17/01/2026', '26/07/2025'], $crawler->filter('#maintenance-done-title + table tbody tr td:first-child')->each(static fn (Crawler $cell): string => $cell->text()));
        self::assertStringContainsString('Unité M4', $crawler->filter('#maintenance-done-title + table tbody tr')->eq(1)->text());
        self::assertSame(['2026', '2025'], $crawler->filter('.maintenance-costs dt')->each(static fn (Crawler $year): string => $year->text()));
        self::assertSame(['77,41 €', '16,00 €'], $crawler->filter('.maintenance-costs dd')->each(static fn (Crawler $cost): string => (string) preg_replace('/\s+/u', ' ', $cost->text())));
        self::assertSelectorExists('a[href="'.self::SLUG.'/materiel/'.$vests->id.'/maintenance/operations/new"]');
        self::assertSelectorExists('a[href="'.self::SLUG.'/materiel/'.$vests->id.'/maintenance/new"]');
        self::assertSelectorExists('a[href="'.self::SLUG.'/materiel/'.$vests->id.'/units/'.$vests->unitByLabel('M4')->id.'/maintenance/new"]');

        $this->logInMember();
        $this->client->request('GET', self::SLUG.'/materiel/'.$vests->id);
        self::assertSelectorNotExists('#maintenance-title');
        self::assertSelectorNotExists('a[href$="/maintenance/new"]');
    }

    #[TestWith(['GET', '/maintenance'])]
    #[TestWith(['GET', '/maintenance/historique'])]
    #[TestWith(['GET', '/materiel/{equipment}/maintenance/operations/new'])]
    #[TestWith(['GET', '/materiel/{equipment}/maintenance/new'])]
    #[TestWith(['GET', '/maintenance/operations/{operation}/edit'])]
    #[TestWith(['POST', '/maintenance/operations/{operation}/delete'])]
    #[TestWith(['GET', '/maintenance/{maintenance}/edit'])]
    #[TestWith(['POST', '/maintenance/{maintenance}/delete'])]
    public function testAMemberWhoIsNotAnAdminIsDenied(string $method, string $path): void
    {
        $boat = $this->boat('Newmatic');
        $operation = MaintenanceOperationFactory::createOne(['equipment' => $boat]);
        $maintenance = MaintenanceFactory::createOne(['equipment' => $boat]);
        $this->logInMember();

        $this->client->request($method, self::SLUG.strtr($path, ['{equipment}' => (string) $boat->id, '{operation}' => (string) $operation->id, '{maintenance}' => (string) $maintenance->id]), 'POST' === $method ? ['_token' => 'csrf-token'] : [], server: ['HTTP_ORIGIN' => 'http://localhost']);

        self::assertResponseStatusCodeSame(403);
    }

    #[TestWith(['GET', '/materiel/{equipment}/maintenance/new'])]
    #[TestWith(['GET', '/maintenance/operations/{operation}/edit'])]
    #[TestWith(['POST', '/maintenance/operations/{operation}/delete'])]
    #[TestWith(['GET', '/maintenance/{maintenance}/edit'])]
    #[TestWith(['POST', '/maintenance/{maintenance}/delete'])]
    public function testTheRecordsOfAnotherAssociationAreNotFound(string $method, string $path): void
    {
        $other = EquipmentFactory::new()->individual()->create();
        $operation = MaintenanceOperationFactory::createOne(['equipment' => $other]);
        $maintenance = MaintenanceFactory::createOne(['equipment' => $other]);
        $this->logInAdmin();

        $this->client->request($method, self::SLUG.strtr($path, ['{equipment}' => (string) $other->id, '{operation}' => (string) $operation->id, '{maintenance}' => (string) $maintenance->id]), 'POST' === $method ? ['_token' => 'csrf-token'] : [], server: ['HTTP_ORIGIN' => 'http://localhost']);

        self::assertResponseStatusCodeSame(404);
    }

    private function logInAdmin(): void
    {
        $this->client->loginUser(UserFactory::new()->associationAdmin()->create(['association' => $this->association]));
    }

    private function logInMember(): void
    {
        $this->client->loginUser(UserFactory::createOne(['association' => $this->association]));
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
}
