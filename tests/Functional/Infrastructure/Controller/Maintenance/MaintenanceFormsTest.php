<?php
declare(strict_types=1);

namespace App\Tests\Functional\Infrastructure\Controller\Maintenance;

use App\Domain\Model\Association;
use App\Domain\Model\Equipment;
use App\Domain\Model\MaintenanceOperation;
use App\Domain\Model\ProcessingMode;
use App\Domain\Model\User;
use App\Domain\Repository\MaintenanceOperationRepository;
use App\Domain\Repository\MaintenanceRepository;
use App\Infrastructure\DataFixtures\Factory\AssociationFactory;
use App\Infrastructure\DataFixtures\Factory\CategoryFactory;
use App\Infrastructure\DataFixtures\Factory\EquipmentFactory;
use App\Infrastructure\DataFixtures\Factory\MaintenanceFactory;
use App\Infrastructure\DataFixtures\Factory\MaintenanceOperationFactory;
use App\Infrastructure\DataFixtures\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * The forms that plan an operation, record a maintenance, and change or delete them (ADR 0026).
 */
final class MaintenanceFormsTest extends WebTestCase
{
    use ClockSensitiveTrait;

    private const string SLUG = '/club-de-voile';

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private Association $association;
    private User $admin;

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
        $this->client->loginUser($this->admin);
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testAnAdminPlansAnOperationWithTheNamesOfTheAssociationSuggested(): void
    {
        $boat = $this->boat();
        MaintenanceOperationFactory::createOne(['equipment' => $boat, 'name' => 'Vidange moteur']);
        MaintenanceOperationFactory::createOne(['name' => 'Autre association']);

        $crawler = $this->client->request('GET', self::SLUG.'/materiel/'.$boat->id.'/maintenance/operations/new');
        self::assertResponseIsSuccessful();
        self::assertSame('maintenance-operation-names', $crawler->filter('#planned_operation_name')->attr('list'));
        self::assertSame(['Vidange moteur'], $crawler->filter('datalist#maintenance-operation-names option')->each(static fn ($option): string => (string) $option->attr('value')));

        $this->client->submitForm('Planifier une opération', [
            'planned_operation[name]' => ' Bougies ',
            'planned_operation[date]' => '2026-04-01',
            'planned_operation[note]' => 'Commander le kit avant',
        ]);

        self::assertResponseRedirects(self::SLUG.'/materiel/'.$boat->id.'#maintenance-title', 303);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-success', 'L’opération a été planifiée.');
        $row = $this->client->getCrawler()->filter('#maintenance-title + .actions + h3 + table tbody tr')->first();
        self::assertStringContainsString('01/04/2026', $row->text());
        self::assertStringContainsString('En retard', $row->text());
        self::assertStringContainsString('Commander le kit avant', $row->text());
    }

    public function testThePlanFormRefusesAnEmptyName(): void
    {
        $boat = $this->boat();
        $this->client->request('GET', self::SLUG.'/materiel/'.$boat->id.'/maintenance/operations/new');

        $this->client->submitForm('Planifier une opération', ['planned_operation[name]' => ' ', 'planned_operation[date]' => '2027-01-15']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([], self::getContainer()->get(MaintenanceOperationRepository::class)->listPlanned($this->association->id));
    }

    public function testAnAdminPlansAnOperationOnAUnitOfAPooledEquipmentOnly(): void
    {
        $vests = $this->pooled('M4');
        $unit = $vests->unitByLabel('M4');

        $this->client->request('GET', self::SLUG.'/materiel/'.$vests->id.'/units/'.$unit->id.'/maintenance/operations/new');
        self::assertSelectorTextContains('.page-header__context', 'Gilets M · Unité M4');
        $this->client->submitForm('Planifier une opération', ['planned_operation[name]' => 'Révision', 'planned_operation[date]' => '2027-01-15']);

        self::assertResponseRedirects();
        $operations = self::getContainer()->get(MaintenanceOperationRepository::class)->listPlanned($this->association->id);
        self::assertSame(['M4'], array_map(static fn (MaintenanceOperation $operation): ?string => $operation->unit?->label, $operations));

        $this->client->request('GET', self::SLUG.'/materiel/'.$this->boat()->id.'/units/'.$unit->id.'/maintenance/operations/new');
        self::assertResponseStatusCodeSame(404);
    }

    public function testAnAdminEditsAndDeletesAPlannedOperation(): void
    {
        $boat = $this->boat();
        $operation = MaintenanceOperationFactory::createOne(['equipment' => $boat, 'name' => 'Bougies', 'date' => new \DateTimeImmutable('2027-01-15')]);

        $this->client->request('GET', self::SLUG.'/maintenance/operations/'.$operation->id.'/edit');
        self::assertSame('2027-01-15', $this->client->getCrawler()->filter('#planned_operation_date')->attr('value'));
        $this->client->submitForm('Enregistrer les modifications', ['planned_operation[name]' => 'Bougies DCPR6E', 'planned_operation[date]' => '2027-02-01']);
        self::assertResponseRedirects(self::SLUG.'/materiel/'.$boat->id.'#maintenance-title', 303);
        $reloaded = self::getContainer()->get(MaintenanceOperationRepository::class)->get($this->association->id, $operation->id);
        self::assertSame(['Bougies DCPR6E', '2027-02-01'], [$reloaded->name, $reloaded->date->format('Y-m-d')]);

        $this->client->request('GET', self::SLUG.'/maintenance/operations/'.$operation->id.'/edit');
        $this->client->submitForm('Supprimer l’opération');
        self::assertResponseRedirects(self::SLUG.'/materiel/'.$boat->id.'#maintenance-title', 303);
        self::assertSame([], self::getContainer()->get(MaintenanceOperationRepository::class)->listPlanned($this->association->id));
    }

    public function testADoneOperationIsNotEditedOrDeletedAsAPlannedOne(): void
    {
        $maintenance = MaintenanceFactory::createOne(['equipment' => $this->boat()]);
        $operation = $maintenance->operations()[0];

        $this->client->request('GET', self::SLUG.'/maintenance/operations/'.$operation->id.'/edit');
        self::assertResponseStatusCodeSame(404);
        $this->client->request('POST', self::SLUG.'/maintenance/operations/'.$operation->id.'/delete', ['_token' => 'csrf-token'], server: ['HTTP_ORIGIN' => 'http://localhost']);
        self::assertResponseStatusCodeSame(404);
    }

    public function testAnAdminRecordsAMaintenanceFromThePlannedOperations(): void
    {
        $boat = $this->boat();
        MaintenanceOperationFactory::createOne(['equipment' => $boat, 'name' => 'Vidange moteur', 'date' => new \DateTimeImmutable('2027-01-15'), 'note' => 'Kit entretien 100h']);
        $pump = MaintenanceOperationFactory::createOne(['equipment' => $boat, 'name' => 'Pompe à eau', 'date' => new \DateTimeImmutable('2026-04-01')]);
        $member = UserFactory::createOne(['association' => $this->association, 'firstName' => 'Yohan', 'lastName' => 'Durand']);

        $crawler = $this->client->request('GET', self::SLUG.'/materiel/'.$boat->id.'/maintenance/new');
        self::assertSame('2026-12-15', $crawler->filter('#maintenance_date')->attr('value'));
        // The planned operations of the item, by date, with the note as default remark.
        self::assertSame(['Pompe à eau Prévue le 01/04/2026 En retard', 'Vidange moteur Prévue le 15/01/2027'], $crawler->filter('.planned-operation__check label')->each(static fn ($label): string => $label->text()));
        self::assertSame('Kit entretien 100h', $crawler->filter('#maintenance_plannedOperations_1_remark')->attr('value'));

        $this->client->submitForm('Enregistrer une maintenance', [
            'maintenance[date]' => '2026-12-14',
            'maintenance[performerMember]' => (string) $member->id,
            'maintenance[comment]' => 'Hivernage',
            'maintenance[plannedOperations][1][done]' => true,
            'maintenance[plannedOperations][1][cost]' => '28,00',
            'maintenance[operations][0][name]' => 'Anodes',
            'maintenance[operations][0][cost]' => '30',
        ]);

        self::assertResponseRedirects(self::SLUG.'/materiel/'.$boat->id.'#maintenance-title', 303);
        $maintenances = self::getContainer()->get(MaintenanceRepository::class)->listByEquipment($this->association->id, $boat->id);
        self::assertCount(1, $maintenances);
        self::assertSame([$member->id->value->toRfc4122(), 'Hivernage', '2026-12-14'], [$maintenances[0]->performer?->id->value->toRfc4122(), $maintenances[0]->comment, $maintenances[0]->date->format('Y-m-d')]);
        self::assertSame(['Vidange moteur', 'Anodes'], array_map(static fn (MaintenanceOperation $operation): string => $operation->name, $maintenances[0]->operations()));
        $oil = $maintenances[0]->operations()[0];
        self::assertSame(['Kit entretien 100h', '2026-12-14', 2800], [$oil->remark, $oil->date->format('Y-m-d'), $oil->cost]);
        self::assertSame(5800, $maintenances[0]->totalCost());
        self::assertSame([(string) $pump->id], array_map(static fn (MaintenanceOperation $operation): string => (string) $operation->id, self::getContainer()->get(MaintenanceOperationRepository::class)->listPlanned($this->association->id)));

        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-success', 'La maintenance a été enregistrée.');
        self::assertSelectorTextContains('#maintenance-done-title + table', 'Yohan Durand');
        self::assertSelectorTextContains('.maintenance-costs', '2026');
    }

    public function testTheRecordFormRefusesAFutureDateNoPerformerAndNoOperation(): void
    {
        $boat = $this->boat();
        $this->client->request('GET', self::SLUG.'/materiel/'.$boat->id.'/maintenance/new');

        $this->client->submitForm('Enregistrer une maintenance', ['maintenance[date]' => '2026-12-16', 'maintenance[operations][0][name]' => 'Bougies', 'maintenance[performerName]' => 'Garage']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.field__errors', 'La date d’une maintenance ne peut pas être après aujourd’hui.');

        $this->client->submitForm('Enregistrer une maintenance', ['maintenance[date]' => '2026-12-15', 'maintenance[operations][0][name]' => 'Bougies', 'maintenance[performerName]' => '']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.field__errors', 'Choisissez un membre ou saisissez le nom de l’intervenant.');

        $this->client->submitForm('Enregistrer une maintenance', ['maintenance[performerMember]' => (string) $this->admin->id, 'maintenance[performerName]' => 'Garage']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.field__errors', 'Choisissez un membre ou saisissez un nom, pas les deux.');

        $this->client->submitForm('Enregistrer une maintenance', ['maintenance[performerName]' => '', 'maintenance[operations][0][name]' => '']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.form-summary', 'Cochez ou ajoutez au moins une opération.');

        self::assertSame([], self::getContainer()->get(MaintenanceRepository::class)->listByEquipment($this->association->id, $boat->id));
    }

    public function testAnAdminRecordsAMaintenanceOfAUnit(): void
    {
        $vests = $this->pooled('M4', 'M5');
        MaintenanceOperationFactory::createOne(['equipment' => $vests, 'name' => 'Révision des gilets']);
        MaintenanceOperationFactory::createOne(['equipment' => $vests, 'unit' => $vests->unitByLabel('M4'), 'name' => 'Sangle M4']);

        $crawler = $this->client->request('GET', self::SLUG.'/materiel/'.$vests->id.'/units/'.$vests->unitByLabel('M4')->id.'/maintenance/new');
        self::assertSame(['Sangle M4'], $crawler->filter('.planned-operation__name')->each(static fn ($name): string => $name->text()));
        $this->client->submitForm('Enregistrer une maintenance', ['maintenance[performerName]' => 'Garage', 'maintenance[plannedOperations][0][done]' => true]);

        self::assertResponseRedirects();
        $maintenances = self::getContainer()->get(MaintenanceRepository::class)->listByEquipment($this->association->id, $vests->id);
        self::assertSame('M4', $maintenances[0]->unit?->label);
    }

    public function testAnAdminEditsAMaintenanceAndItsOperations(): void
    {
        $boat = $this->boat();
        $maintenance = MaintenanceFactory::createOne([
            'equipment' => $boat,
            'date' => new \DateTimeImmutable('2026-12-10'),
            'performerName' => 'Yohan',
            'operations' => [['Vidange moteur', null, 2800], ['Graissage', null, 0]],
        ]);

        $crawler = $this->client->request('GET', self::SLUG.'/maintenance/'.$maintenance->id.'/edit');
        self::assertResponseIsSuccessful();
        $form = $crawler->selectButton('Enregistrer les modifications')->form();
        /** @var array{maintenance: array{operations: array<int, array<string, string>>}&array<string, mixed>} $values */
        $values = $form->getPhpValues();
        $values['maintenance']['date'] = '2026-12-12';
        $values['maintenance']['performerName'] = 'Garage Marine 08';
        $values['maintenance']['operations'][0]['remark'] = 'Huile 4T';
        // The second operation is removed, and a new one is added, as the Stimulus controller does.
        unset($values['maintenance']['operations'][1]);
        $values['maintenance']['operations'][2] = ['id' => '', 'name' => 'Anodes', 'remark' => '', 'cost' => '30'];
        $this->client->request('POST', $form->getUri(), $values);

        self::assertResponseRedirects(self::SLUG.'/materiel/'.$boat->id.'#maintenance-title', 303);
        $this->em->clear();
        $loaded = self::getContainer()->get(MaintenanceRepository::class)->listByEquipment($this->association->id, $boat->id)[0];
        self::assertSame(['2026-12-12', 'Garage Marine 08'], [$loaded->date->format('Y-m-d'), $loaded->performerName]);
        self::assertSame(
            [['Vidange moteur', 'Huile 4T', '2026-12-12'], ['Anodes', null, '2026-12-12']],
            array_map(static fn (MaintenanceOperation $operation): array => [$operation->name, $operation->remark, $operation->date->format('Y-m-d')], $loaded->operations()),
        );
    }

    public function testTheEditFormKeepsAtLeastOneOperation(): void
    {
        $maintenance = MaintenanceFactory::createOne(['equipment' => $this->boat()]);

        $crawler = $this->client->request('GET', self::SLUG.'/maintenance/'.$maintenance->id.'/edit');
        $form = $crawler->selectButton('Enregistrer les modifications')->form();
        /** @var array{maintenance: array<string, mixed>} $values */
        $values = $form->getPhpValues();
        unset($values['maintenance']['operations']);
        $this->client->request('POST', $form->getUri(), $values);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.form-summary', 'Cochez ou ajoutez au moins une opération.');
    }

    public function testDeletingAMaintenanceDeletesItsOperationsAndTheAuditLogRecordsIt(): void
    {
        $boat = $this->boat();
        $planned = MaintenanceOperationFactory::createOne(['equipment' => $boat]);
        $maintenance = MaintenanceFactory::createOne(['equipment' => $boat, 'plannedOperations' => [$planned], 'operations' => [['Anodes', null, 3000]]]);

        $this->client->request('GET', self::SLUG.'/maintenance/'.$maintenance->id.'/edit');
        $this->client->submitForm('Supprimer la maintenance');

        self::assertResponseRedirects(self::SLUG.'/materiel/'.$boat->id.'#maintenance-title', 303);
        $connection = $this->em->getConnection();
        self::assertSame(0, $connection->fetchOne('SELECT COUNT(*)::int FROM maintenance_operation WHERE equipment_id = ?', [(string) $boat->id]));
        self::assertSame(
            ['maintenance.deleted' => 1, 'maintenance_operation.deleted' => 2],
            $connection->fetchAllKeyValue("SELECT action, COUNT(*) FROM audit_log WHERE action LIKE '%.deleted' AND actor_id = ? GROUP BY action ORDER BY action", [(string) $this->admin->id]),
        );
    }

    private function boat(): Equipment
    {
        $category = CategoryFactory::createOne(['association' => $this->association, 'processingMode' => ProcessingMode::Individual]);

        return EquipmentFactory::createOne(['category' => $category, 'name' => 'Newmatic']);
    }

    private function pooled(string ...$labels): Equipment
    {
        $category = CategoryFactory::createOne(['association' => $this->association, 'processingMode' => ProcessingMode::Pooled]);

        return EquipmentFactory::createOne(['category' => $category, 'name' => 'Gilets M', 'unitLabels' => $labels]);
    }
}
