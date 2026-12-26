<?php
declare(strict_types=1);

namespace App\Tests\Functional\Infrastructure\Controller\InventoryBook;

use App\Domain\Model\Association;
use App\Domain\Model\AttributeType;
use App\Domain\Model\Category;
use App\Domain\Model\Equipment;
use App\Domain\Model\EquipmentState;
use App\Domain\Model\ProcessingMode;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\Repository\UserRepository;
use App\Domain\ValueObject\Email;
use App\Domain\ValueObject\Rna;
use App\Domain\ValueObject\Siret;
use App\Infrastructure\DataFixtures\AppStory;
use App\Infrastructure\DataFixtures\Factory\AssociationFactory;
use App\Infrastructure\DataFixtures\Factory\CategoryFactory;
use App\Infrastructure\DataFixtures\Factory\EquipmentFactory;
use App\Infrastructure\DataFixtures\Factory\MaintenanceFactory;
use App\Infrastructure\DataFixtures\Factory\MaintenanceOperationFactory;
use App\Infrastructure\DataFixtures\Factory\StorageLocationFactory;
use App\Infrastructure\DataFixtures\Factory\UserFactory;
use App\Tests\Support\FakeGotenberg;
use Doctrine\Bundle\DoctrineBundle\DataCollector\DoctrineDataCollector;
use Doctrine\ORM\EntityManagerInterface;
use Finite\StateMachine;
use Symfony\Bridge\PhpUnit\Attribute\UseRecord;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpKernel\Profiler\Profile;

final class ShowInventoryBookTest extends WebTestCase
{
    use ClockSensitiveTrait;

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private Association $association;
    private ?FakeGotenberg $gotenberg = null;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        // One kernel for the whole test, so that the requests run in the transaction of the test.
        $this->client->disableReboot();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();
        $this->association = AssociationFactory::createOne([
            'name' => 'Club de voile',
            'rna' => new Rna('W751234567'),
            'siret' => new Siret('73282932000074'),
        ]);
        // Two full years after the entry date of the equipment of the tests.
        self::mockTime('2017-03-01 10:00:00');
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testItShowsTheCoverTheTableOfContentsAndTheTotalsOfEachCategory(): void
    {
        $this->logInAdmin();
        $boats = $this->category('Bateaux moteur', ProcessingMode::Individual);
        $this->equipment($boats, 'Newmatic', ['priceAtArrival' => 650_000, 'yearlyDecrease' => '12']);
        $buoys = $this->category('Bouées', ProcessingMode::Quantity);
        $this->equipment($buoys, 'Bouées de parcours', ['priceAtArrival' => 4_000, 'quantity' => 6, 'yearlyDecrease' => '10']);
        $dinghies = $this->category('Dériveurs', ProcessingMode::Pooled);
        $lasers = $this->equipment($dinghies, 'Lasers', ['priceAtArrival' => 750_000, 'yearlyDecrease' => '8', 'unitLabels' => ['1', '2']]);
        $lasers->addUnit('3', EquipmentState::InService, 500_000);
        $this->repository()->save($lasers);

        $crawler = $this->book();

        self::assertSame('Livret d’inventaire | Club de voile', $crawler->filter('title')->text());
        self::assertSame('Club de voile', $crawler->filter('.inventory-book__cover h2')->text());
        self::assertSame(
            ['RNA' => 'W751234567', 'SIRET' => '73282932000074', 'Imprimé le' => '01/03/2017'],
            self::pairs($crawler->filter('.inventory-book__identity')),
        );
        self::assertSame(
            ['Matériels' => '3', 'Articles' => '10', 'Prix à l’arrivée total' => '26 740,00 €', 'Valeur actuelle totale' => '21 932,00 €'],
            self::pairs($crawler->filter('.inventory-book__cover .inventory-book__totals')),
        );
        self::assertCount(0, $crawler->filter('.inventory-book__cover .inventory-book__note'));
        self::assertSame(
            ['Bateaux moteur 1 matériel', 'Bouées 1 matériel', 'Dériveurs 1 matériel'],
            $crawler->filter('.inventory-book__toc li')->each(static fn (Crawler $item): string => $item->text()),
        );
        self::assertSame(
            [
                ['Bateaux moteur', 'Pièce unique', ['Prix à l’arrivée total' => '6 500,00 €', 'Valeur actuelle totale' => '4 940,00 €']],
                ['Bouées', 'Quantité', ['Prix à l’arrivée total' => '240,00 €', 'Valeur actuelle totale' => '192,00 €']],
                ['Dériveurs', 'Unités identifiées', ['Prix à l’arrivée total' => '20 000,00 €', 'Valeur actuelle totale' => '16 800,00 €']],
            ],
            $crawler->filter('.inventory-book__category-header')->each(static fn (Crawler $header): array => [
                $header->filter('h2')->text(),
                $header->filter('p')->text(),
                self::pairs($header->filter('dl')),
            ]),
        );
        self::assertSame(
            ['Newmatic', 'Bouées de parcours', 'Lasers'],
            $crawler->filter('.inventory-book__equipment h3')->each(static fn (Crawler $title): string => $title->text()),
        );
        self::assertSame(
            [
                'Prix à l’arrivée d’un article' => '40,00 €',
                'Valeur actuelle d’un article' => '32,00 €',
                'Prix de remplacement estimé d’un article' => 'Non renseigné',
                'Prix à l’arrivée total' => '240,00 €',
                'Valeur actuelle totale' => '192,00 €',
            ],
            self::pairs($this->block($crawler, 'Bouées de parcours')->filter('.inventory-book__values')),
        );
        // An individual equipment has the values of one item only.
        self::assertSame(
            ['Prix à l’arrivée d’un article', 'Valeur actuelle d’un article', 'Prix de remplacement estimé d’un article'],
            array_keys(self::pairs($this->block($crawler, 'Newmatic')->filter('.inventory-book__values'))),
        );
    }

    public function testItShowsTheIdentityTheStateTheAttributesAndTheNotesOfAnEquipment(): void
    {
        $this->logInAdmin();
        $boats = CategoryFactory::createOne([
            'association' => $this->association,
            'name' => 'Bateaux moteur',
            'processingMode' => ProcessingMode::Individual,
            'attributes' => ['Moteur' => AttributeType::Text, 'Puissance (ch)' => AttributeType::Number, 'Filtre à huile' => AttributeType::Text],
        ]);
        $boat = $this->equipment($boats, 'Newmatic', [
            'serialNumber' => 'CH-1234',
            'internalReference' => 'B-01',
            'storageLocation' => StorageLocationFactory::createOne(['association' => $this->association, 'name' => 'Hangar']),
            'locationDetail' => 'Rack 01',
            'manufacturingYear' => '2012',
            'notes' => 'Bâche neuve',
            'attributeValues' => ['Moteur' => 'Yamaha', 'Puissance (ch)' => 25],
        ]);
        $boat->applyTransition(new StateMachine(), EquipmentState::PUT_OUT_OF_SERVICE, 'Hélice tordue');
        $this->repository()->save($boat);
        $this->equipment($boats, 'Semi-rigide');

        $crawler = $this->book();

        $block = $this->block($crawler, 'Newmatic');
        self::assertSame('Hors-service', $block->filter('.state')->text());
        self::assertSame('Commentaire d’état : Hélice tordue', $block->filter('.status-comment')->text());
        self::assertSame(
            [
                'Mode de traitement' => 'Pièce unique',
                'Numéro de série ou immatriculation' => 'CH-1234',
                'Référence interne' => 'B-01',
                'Emplacement' => 'Hangar, Rack 01',
                'Date d’entrée à l’inventaire' => '15/02/2015',
                'Année de fabrication' => '2012',
                'Moteur' => 'Yamaha',
                'Puissance (ch)' => '25',
                'Notes' => 'Bâche neuve',
            ],
            self::pairs($block->filter('.inventory-book__fields')->first()),
        );
        // The empty fields are left out.
        self::assertSame(
            ['Mode de traitement' => 'Pièce unique', 'Date d’entrée à l’inventaire' => '15/02/2015'],
            self::pairs($this->block($crawler, 'Semi-rigide')->filter('.inventory-book__fields')->first()),
        );
    }

    public function testItLeavesOutTheDecommissionedItemsAndKeepsThePlannedOnesOutOfTheTotals(): void
    {
        $this->logInAdmin();
        $stateMachine = new StateMachine();
        $boats = $this->category('Bateaux', ProcessingMode::Individual);
        $this->equipment($boats, 'Laser prévu', ['priceAtArrival' => 100_000, 'state' => EquipmentState::Planned]);
        $retired = $this->equipment($boats, 'Laser décommissionné', ['priceAtArrival' => 100_000]);
        $retired->applyTransition($stateMachine, EquipmentState::DECOMMISSION);
        $this->repository()->save($retired);
        $this->equipment($boats, 'Laser en service', ['priceAtArrival' => 100_000]);
        $vests = $this->equipment($this->category('Gilets', ProcessingMode::Pooled), 'Gilets', ['priceAtArrival' => 4_500, 'unitLabels' => ['M1']]);
        $vests->addUnit('M2', EquipmentState::Planned);
        $m3 = $vests->addUnit('M3', EquipmentState::InService);
        $vests->applyUnitTransition($stateMachine, $m3->id, EquipmentState::DECOMMISSION);
        $this->repository()->save($vests);
        $retiredCategory = $this->category('Réformés', ProcessingMode::Individual);
        $old = $this->equipment($retiredCategory, 'Vieux zodiac');
        $old->applyTransition($stateMachine, EquipmentState::DECOMMISSION);
        $this->repository()->save($old);

        $crawler = $this->book();

        self::assertSame(
            ['Laser en service', 'Laser prévu', 'Gilets'],
            $crawler->filter('.inventory-book__equipment h3')->each(static fn (Crawler $title): string => $title->text()),
        );
        self::assertSame(['Bateaux 2 matériels', 'Gilets 1 matériel'], $crawler->filter('.inventory-book__toc li')->each(static fn (Crawler $item): string => $item->text()));
        self::assertSame(
            ['Matériels' => '3', 'Articles' => '4', 'Prix à l’arrivée total' => '1 045,00 €', 'Valeur actuelle totale' => '1 045,00 €'],
            self::pairs($crawler->filter('.inventory-book__cover .inventory-book__totals')),
        );
        self::assertSame('Le matériel prévu figure dans le livret, mais pas dans les totaux.', $crawler->filter('.inventory-book__cover .inventory-book__note')->text());
        self::assertSame('Prévu', $this->block($crawler, 'Laser prévu')->filter('.state')->text());
        self::assertSame('Les articles prévus ne sont pas comptés dans les totaux.', $this->block($crawler, 'Laser prévu')->filter('.inventory-book__note')->text());
        self::assertSame(
            [['M1', 'En service', '45,00 €'], ['M2', 'Prévu', '45,00 €']],
            self::rows($this->block($crawler, 'Gilets')->filter('.inventory-book__table')),
        );
        self::assertSame(
            ['Prix à l’arrivée total' => '45,00 €', 'Valeur actuelle totale' => '45,00 €'],
            array_slice(self::pairs($this->block($crawler, 'Gilets')->filter('.inventory-book__values')), 3),
        );
    }

    public function testItShowsTheLocationOfTheUnitsWhenOneHasItsOwn(): void
    {
        $this->logInAdmin();
        $dinghies = $this->category('Dériveurs', ProcessingMode::Pooled);
        $this->equipment($dinghies, 'Lasers', [
            'storageLocation' => StorageLocationFactory::createOne(['association' => $this->association, 'name' => 'Hangar']),
            'locationDetail' => 'Rack 01',
            'unitLabels' => ['1', '2', '3'],
            'unitLocations' => ['2' => StorageLocationFactory::createOne(['association' => $this->association, 'name' => 'Remorque'])],
            'unitLocationDetails' => ['3' => 'Rack 02'],
        ]);

        $crawler = $this->book();

        self::assertSame(
            [['1', 'En service', 'Hangar, Rack 01', 'Non renseigné'], ['2', 'En service', 'Remorque', 'Non renseigné'], ['3', 'En service', 'Hangar, Rack 02', 'Non renseigné']],
            self::rows($this->block($crawler, 'Lasers')->filter('.inventory-book__table')),
        );
    }

    public function testTheCoverSaysThatTheTotalsAreIncompleteAndAMissingPriceIsNotSet(): void
    {
        $this->logInAdmin();
        $this->equipment($this->category('Bateaux', ProcessingMode::Individual), 'Zodiac');
        $lasers = $this->equipment($this->category('Dériveurs', ProcessingMode::Pooled), 'Lasers', ['unitLabels' => ['1']]);
        $lasers->addUnit('2', EquipmentState::InService, 500_000);
        $this->repository()->save($lasers);

        $crawler = $this->book();

        self::assertSame('2 matériels n’ont pas de prix pour tous leurs articles : le total est incomplet.', $crawler->filter('.inventory-book__cover .inventory-book__note')->text());
        self::assertSame('Non renseigné', self::pairs($this->block($crawler, 'Zodiac')->filter('.inventory-book__values'))['Prix à l’arrivée d’un article']);
        self::assertSame('Un article n’a pas de prix : les totaux sont incomplets.', $this->block($crawler, 'Lasers')->filter('.inventory-book__note')->text());
        self::assertSame([['1', 'En service', 'Non renseigné'], ['2', 'En service', '5 000,00 €']], self::rows($this->block($crawler, 'Lasers')->filter('.inventory-book__table')));
    }

    public function testItShowsTheThreeLatestMaintenancesAndThePlannedOperations(): void
    {
        $this->logInAdmin();
        $boat = $this->equipment($this->category('Bateaux', ProcessingMode::Individual), 'Newmatic');
        foreach (['2016-01-17', '2016-06-14', '2015-07-26'] as $date) {
            MaintenanceFactory::createOne(['equipment' => $boat, 'date' => new \DateTimeImmutable($date), 'performerName' => 'Garage', 'operations' => [['Vidange', 'Huile 10W40', 2_800]]]);
        }
        MaintenanceFactory::createOne(['equipment' => $boat, 'date' => new \DateTimeImmutable('2017-02-01'), 'performerName' => 'Yohan', 'operations' => [['Bougies', null, 1_600], ['Graissage', null, null]]]);
        $vests = $this->equipment($this->category('Gilets', ProcessingMode::Pooled), 'Gilets', ['unitLabels' => ['M1', 'M2']]);
        MaintenanceFactory::createOne(['equipment' => $vests, 'unit' => $vests->unitByLabel('M1'), 'date' => new \DateTimeImmutable('2017-01-10'), 'performerName' => 'Léa', 'operations' => [['Sangle', null, 500]]]);
        MaintenanceOperationFactory::createOne(['equipment' => $boat, 'name' => 'Hélice', 'date' => new \DateTimeImmutable('2017-04-01'), 'note' => 'Commander']);
        MaintenanceOperationFactory::createOne(['equipment' => $boat, 'name' => 'Antifouling', 'date' => new \DateTimeImmutable('2017-02-15')]);
        MaintenanceOperationFactory::createOne(['equipment' => $vests, 'unit' => $vests->unitByLabel('M2'), 'name' => 'Boucle', 'date' => new \DateTimeImmutable('2017-05-01')]);
        MaintenanceOperationFactory::createOne(['equipment' => $vests, 'name' => 'Révision', 'date' => new \DateTimeImmutable('2017-06-01')]);

        $crawler = $this->book();

        // The fourth maintenance, the oldest, is left out.
        self::assertSame(
            [
                ['01/02/2017', 'Yohan', 'Bougies · 16,00 € Graissage', '16,00 €'],
                ['14/06/2016', 'Garage', 'Vidange · 28,00 €Huile 10W40', '28,00 €'],
                ['17/01/2016', 'Garage', 'Vidange · 28,00 €Huile 10W40', '28,00 €'],
            ],
            self::rows($this->block($crawler, 'Newmatic')->filter('.inventory-book__maintenances')),
        );
        self::assertSame(
            [['10/01/2017', 'Léa Unité M1', 'Sangle · 5,00 €', '5,00 €']],
            self::rows($this->block($crawler, 'Gilets')->filter('.inventory-book__maintenances')),
        );
        self::assertSame(
            [['15/02/2017 En retard', 'Antifouling', ''], ['01/04/2017', 'Hélice', 'Commander']],
            self::rows($this->block($crawler, 'Newmatic')->filter('.inventory-book__planned')),
        );
        self::assertSame(
            [['01/05/2017', 'Boucle', 'M2', ''], ['01/06/2017', 'Révision', 'Tout le matériel', '']],
            self::rows($this->block($crawler, 'Gilets')->filter('.inventory-book__planned')),
        );
    }

    public function testItShowsTheUnitsWithTheAttributeValuesThatReplaceTheOnesOfTheEquipment(): void
    {
        $this->logInAdmin();
        $category = CategoryFactory::createOne([
            'association' => $this->association,
            'name' => 'Dériveurs',
            'processingMode' => ProcessingMode::Pooled,
            'attributes' => ['Voile' => AttributeType::Text],
        ]);
        $lasers = $this->equipment($category, 'Lasers', [
            'priceAtArrival' => 100_000,
            'attributeValues' => ['Voile' => 'Standard'],
            'unitLabels' => ['1', '2'],
            'unitAttributeValues' => ['2' => ['Voile' => 'Radial']],
        ]);
        $lasers->applyUnitTransition(new StateMachine(), $lasers->unitByLabel('1')->id, EquipmentState::SEND_TO_MAINTENANCE, 'Mât fendu');
        $this->repository()->save($lasers);

        $crawler = $this->book();

        $block = $this->block($crawler, 'Lasers');
        self::assertSame('Standard', self::pairs($block->filter('.inventory-book__fields')->first())['Voile']);
        self::assertSame(
            [['1', 'En maintenance Commentaire d’état : Mât fendu', '', '1 000,00 €'], ['2', 'En service', 'Voile Radial', '1 000,00 €']],
            self::rows($block->filter('.inventory-book__table')),
        );
    }

    /**
     * On paper, an equipment breaks across two pages between its parts only, and a heading stays with its content
     * (issue #75). The tables have a header row, which Chromium repeats on each page.
     */
    public function testAnEquipmentIsMadeOfPartsThatKeepTheirHeadingWithTheirContent(): void
    {
        $this->logInAdmin();
        $this->equipment($this->category('Bateaux', ProcessingMode::Individual), 'Newmatic');
        $this->equipment($this->category('Gilets', ProcessingMode::Pooled), 'Gilets', ['unitLabels' => ['M1', 'M2']]);

        $crawler = $this->book();

        $headings = static fn (Crawler $block): array => $block->filter(':scope > .inventory-book__part')->each(
            static fn (Crawler $part): string => $part->filter(':scope > :is(h3, h4)')->text(),
        );
        self::assertSame(['Newmatic', 'Valeurs', 'Dernières maintenances', 'Opérations planifiées'], $headings($this->block($crawler, 'Newmatic')));
        self::assertSame(['Gilets', 'Valeurs', 'Unités', 'Dernières maintenances', 'Opérations planifiées'], $headings($this->block($crawler, 'Gilets')));
        self::assertCount(0, $crawler->filter('.inventory-book__equipment > :not(.inventory-book__part)'));
        foreach ($crawler->filter('.inventory-book table') as $table) {
            self::assertCount(1, (new Crawler($table))->filter(':scope > thead'));
        }
    }

    /**
     * The exchange with Gotenberg is recorded: SYMFONY_HTTP_RECORDER=record records it again, with the gotenberg
     * service of compose.yaml.
     */
    #[UseRecord]
    public function testTheBookIsAPdfThatTheBrowserShows(): void
    {
        $this->logInAdmin();
        $this->equipment($this->category('Bateaux', ProcessingMode::Individual), 'Newmatic', ['priceAtArrival' => 650_000]);

        $this->client->request('GET', $this->url());

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/pdf');
        self::assertResponseHeaderSame('Content-Disposition', 'inline; filename=livret-inventaire-club-de-voile-2017-03-01.pdf');
        self::assertStringStartsWith('%PDF-', $this->client->getInternalResponse()->getContent());
    }

    /**
     * Gotenberg gets the HTML with the stylesheets and the fonts, because it can't call the application.
     */
    public function testTheBookComesWithItsStylesheetsAndItsFonts(): void
    {
        $this->logInAdmin();

        $this->book();

        self::assertEqualsCanonicalizing(
            [
                'index.html',
                'tokens.css', 'base.css', 'components.css', 'app.css', 'pdf.css',
                'archivo-latin.woff2', 'archivo-latin-ext.woff2', 'archivo-narrow-latin.woff2', 'archivo-narrow-latin-ext.woff2',
            ],
            $this->gotenberg?->fileNames(),
        );
    }

    public function testItShowsTheEquipmentOfTheAssociationOnly(): void
    {
        $this->logInAdmin();
        $other = EquipmentFactory::createOne([
            'category' => CategoryFactory::new(['association' => AssociationFactory::new(), 'processingMode' => ProcessingMode::Individual]),
            'name' => 'Voilier',
            'priceAtArrival' => 100_000,
        ]);
        MaintenanceFactory::createOne(['equipment' => $other, 'date' => new \DateTimeImmutable('2017-01-01')]);
        MaintenanceOperationFactory::createOne(['equipment' => $other]);

        $crawler = $this->book();

        self::assertSame('Aucun matériel dans le livret.', $crawler->filter('.inventory-book .empty')->text());
        self::assertCount(0, $crawler->filter('.inventory-book__equipment'));
    }

    public function testAMemberWhoIsNotAnAdminIsRefused(): void
    {
        $this->client->loginUser(UserFactory::createOne(['association' => $this->association]));

        $this->client->request('GET', $this->url());

        self::assertResponseStatusCodeSame(403);
    }

    public function testTheAdminOfAnotherAssociationIsRefused(): void
    {
        $this->client->loginUser(UserFactory::new()->associationAdmin()->create(['association' => AssociationFactory::createOne()]));

        $this->client->request('GET', $this->url());

        self::assertResponseStatusCodeSame(403);
    }

    public function testTheValuationScreenLinksToTheBook(): void
    {
        $this->logInAdmin();

        $crawler = $this->client->request('GET', '/'.$this->association->slug->value.'/materiel/valorisation');

        $link = $crawler->filter('.page-header')->selectLink('Livret d’inventaire');
        self::assertSame($this->url(), $link->attr('href'));
        self::assertSame('_blank', $link->attr('target'));
    }

    /**
     * The number of queries doesn't depend on the number of equipment, units and maintenances: a query in a loop (a
     * N+1) would add queries for each one.
     */
    public function testTheNumberOfQueriesDoesNotGrowWithTheInventory(): void
    {
        // After the dates of the fixtures.
        self::mockTime('2026-12-15 10:00:00');
        AppStory::load();
        $association = $this->em->getRepository(Association::class)->findOneBy(['name' => 'Club de Voile des Vieilles-Forges de Charleville-Mézières']);
        self::assertNotNull($association);
        $admin = self::getContainer()->get(UserRepository::class)->findByEmail(new Email('cvvfcm@example.com'));
        self::assertNotNull($admin);
        $this->client->loginUser($admin);
        $url = '/'.$association->slug->value.'/livret-inventaire';

        // The user and the association; the equipment with their categories and units, the ids of the latest
        // maintenances, these maintenances, and the planned operations.
        self::assertSame(6, $this->countQueries($url));

        $boats = CategoryFactory::createOne(['association' => $association, 'processingMode' => ProcessingMode::Individual]);
        $vests = CategoryFactory::createOne(['association' => $association, 'processingMode' => ProcessingMode::Pooled]);
        foreach (range(1, 5) as $index) {
            $boat = EquipmentFactory::createOne(['category' => $boats, 'name' => 'Bateau '.$index]);
            MaintenanceFactory::createMany(2, ['equipment' => $boat]);
            MaintenanceOperationFactory::createOne(['equipment' => $boat]);
            $pooled = EquipmentFactory::createOne(['category' => $vests, 'name' => 'Gilets '.$index, 'unitLabels' => ['A', 'B', 'C']]);
            MaintenanceFactory::createOne(['equipment' => $pooled, 'unit' => $pooled->unitByLabel('A')]);
        }
        $this->em->clear();

        self::assertSame(6, $this->countQueries($url));
    }

    private function countQueries(string $url): int
    {
        $this->em->clear();
        // The kernel doesn't reboot between the requests, so the queries of the factories would be counted too.
        self::getContainer()->get('doctrine.debug_data_holder')->reset();
        $this->gotenberg ??= FakeGotenberg::replace(self::getContainer());
        $this->client->enableProfiler();
        $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
        $profile = $this->client->getProfile();
        self::assertInstanceOf(Profile::class, $profile);
        $collector = $profile->getCollector('db');
        \assert($collector instanceof DoctrineDataCollector);

        return $collector->getQueryCount();
    }

    private function logInAdmin(): void
    {
        $this->client->loginUser(UserFactory::new()->associationAdmin()->create(['association' => $this->association]));
    }

    private function category(string $name, ProcessingMode $processingMode): Category
    {
        return CategoryFactory::createOne(['association' => $this->association, 'name' => $name, 'processingMode' => $processingMode]);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function equipment(Category $category, string $name, array $attributes = []): Equipment
    {
        return EquipmentFactory::createOne(['category' => $category, 'name' => $name, 'inventoryEntryDate' => new \DateTimeImmutable('2015-02-15')] + $attributes);
    }

    private function repository(): EquipmentRepository
    {
        return self::getContainer()->get(EquipmentRepository::class);
    }

    /**
     * The HTML of the book, as Gotenberg receives it.
     */
    private function book(): Crawler
    {
        $this->gotenberg ??= FakeGotenberg::replace(self::getContainer());

        $this->client->request('GET', $this->url());

        self::assertResponseIsSuccessful();

        return $this->gotenberg->html();
    }

    private function url(): string
    {
        return '/'.$this->association->slug->value.'/livret-inventaire';
    }

    private function block(Crawler $crawler, string $name): Crawler
    {
        return $crawler->filter('.inventory-book__equipment')->reduce(static fn (Crawler $block): bool => $name === $block->filter('h3')->text());
    }

    /**
     * The terms and the descriptions of a definition list, with normal spaces instead of the non-breaking spaces of the
     * amounts.
     *
     * @return array<string, string>
     */
    private static function pairs(Crawler $list): array
    {
        return array_combine(
            $list->filter(':scope > dt')->each(static fn (Crawler $term): string => self::text($term)),
            $list->filter(':scope > dd')->each(static fn (Crawler $description): string => self::text($description)),
        );
    }

    /**
     * @return list<list<string>>
     */
    private static function rows(Crawler $table): array
    {
        return $table->filter('tbody tr')->each(
            static fn (Crawler $row): array => $row->filter(':scope > td')->each(static fn (Crawler $cell): string => self::text($cell)),
        );
    }

    private static function text(Crawler $node): string
    {
        return str_replace(["\u{202f}", "\u{a0}"], ' ', $node->text());
    }
}
