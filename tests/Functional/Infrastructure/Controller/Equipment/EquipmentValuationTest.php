<?php
declare(strict_types=1);

namespace App\Tests\Functional\Infrastructure\Controller\Equipment;

use App\Domain\Model\Association;
use App\Domain\Model\Category;
use App\Domain\Model\Equipment;
use App\Domain\Model\EquipmentState;
use App\Domain\Model\ProcessingMode;
use App\Domain\Repository\EquipmentRepository;
use App\Infrastructure\DataFixtures\Factory\AssociationFactory;
use App\Infrastructure\DataFixtures\Factory\CategoryFactory;
use App\Infrastructure\DataFixtures\Factory\EquipmentFactory;
use App\Infrastructure\DataFixtures\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Finite\StateMachine;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;

final class EquipmentValuationTest extends WebTestCase
{
    use ClockSensitiveTrait;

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
        $this->association = AssociationFactory::createOne(['name' => 'Club de voile']);
        // Two full years after the entry date of the equipment of the tests.
        self::mockTime('2017-03-01 10:00:00');
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testItShowsTheTotalsOfEachProcessingModeByCategory(): void
    {
        $this->logInAdmin();
        $boats = $this->category('Bateaux moteur', ProcessingMode::Individual);
        $this->equipment($boats, 'Newmatic', ['priceAtArrival' => 650_000, 'yearlyDecrease' => '12']);
        $cones = $this->category('Bouées', ProcessingMode::Quantity);
        $this->equipment($cones, 'Bouées de parcours', ['priceAtArrival' => 4_000, 'quantity' => 6, 'yearlyDecrease' => '10']);
        $dinghies = $this->category('Dériveurs', ProcessingMode::Pooled);
        $lasers = $this->equipment($dinghies, 'Lasers', ['priceAtArrival' => 750_000, 'yearlyDecrease' => '8', 'unitLabels' => ['1', '2']]);
        $lasers->addUnit('3', EquipmentState::InService, 500_000);
        $this->repository()->save($lasers);

        $crawler = $this->client->request('GET', $this->url());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h1', 'Valorisation du matériel');
        self::assertSelectorTextContains('.page-header__context', 'Valeur actuelle au 01/03/2017.');
        self::assertSelectorNotExists('.flash-error');
        self::assertSame(
            [
                ['Bateaux moteur'],
                ['Newmatic', '1', '6 500,00 €', '4 940,00 €'],
                ['Sous-total : Bateaux moteur', '6 500,00 €', '4 940,00 €'],
                ['Bouées'],
                ['Bouées de parcours', '6', '240,00 €', '192,00 €'],
                ['Sous-total : Bouées', '240,00 €', '192,00 €'],
                ['Dériveurs'],
                ['Lasers', '3', '20 000,00 €', '16 800,00 €'],
                ['Sous-total : Dériveurs', '20 000,00 €', '16 800,00 €'],
                ['Total de l’association', '26 740,00 €', '21 932,00 €'],
            ],
            self::rows($crawler),
        );
    }

    public function testPlannedAndDecommissionedItemsDontCount(): void
    {
        $this->logInAdmin();
        $stateMachine = new StateMachine();
        $boats = $this->category('Bateaux', ProcessingMode::Individual);
        $this->equipment($boats, 'Laser prévu', ['priceAtArrival' => 100_000, 'state' => EquipmentState::Planned]);
        $retired = $this->equipment($boats, 'Laser décommissionné', ['priceAtArrival' => 100_000]);
        $retired->applyTransition($stateMachine, EquipmentState::DECOMMISSION);
        $this->repository()->save($retired);
        $this->equipment($boats, 'Laser hors-service', ['priceAtArrival' => 100_000, 'state' => EquipmentState::InService])
            ->applyTransition($stateMachine, EquipmentState::PUT_OUT_OF_SERVICE);
        $vests = $this->equipment($this->category('Gilets', ProcessingMode::Pooled), 'Gilets', ['priceAtArrival' => 4_500, 'unitLabels' => ['M1']]);
        $vests->addUnit('M2', EquipmentState::Planned);
        $m3 = $vests->addUnit('M3', EquipmentState::InService);
        $vests->applyUnitTransition($stateMachine, $m3->id, EquipmentState::DECOMMISSION);
        $this->repository()->save($vests);
        $this->equipment($this->category('Habitables', ProcessingMode::Individual), 'Sprinto', ['priceAtArrival' => 900_000, 'state' => EquipmentState::Planned]);
        $this->em->flush();

        $crawler = $this->client->request('GET', $this->url());

        self::assertSame(
            [
                ['Bateaux'],
                ['Laser hors-service', '1', '1 000,00 €', '1 000,00 €'],
                ['Sous-total : Bateaux', '1 000,00 €', '1 000,00 €'],
                ['Gilets'],
                ['Gilets', '1', '45,00 €', '45,00 €'],
                ['Sous-total : Gilets', '45,00 €', '45,00 €'],
                ['Total de l’association', '1 045,00 €', '1 045,00 €'],
            ],
            self::rows($crawler),
        );
    }

    public function testAnEquipmentWithNoPriceIsListedAndTheScreenSaysThatTheTotalIsIncomplete(): void
    {
        $this->logInAdmin();
        $boats = $this->category('Bateaux', ProcessingMode::Individual);
        $this->equipment($boats, 'Zodiac');
        $lasers = $this->equipment($this->category('Dériveurs', ProcessingMode::Pooled), 'Lasers', ['unitLabels' => ['1']]);
        $lasers->addUnit('2', EquipmentState::InService, 500_000);
        $this->repository()->save($lasers);

        $crawler = $this->client->request('GET', $this->url());

        self::assertSelectorTextSame('.flash-error', '2 matériels n’ont pas de prix pour tous leurs articles : le total est incomplet.');
        self::assertSame(
            [
                ['Bateaux'],
                ['Zodiac Prix incomplet', '1', '0,00 €', '0,00 €'],
                ['Sous-total : Bateaux', '0,00 €', '0,00 €'],
                ['Dériveurs'],
                ['Lasers Prix incomplet', '2', '5 000,00 €', '5 000,00 €'],
                ['Sous-total : Dériveurs', '5 000,00 €', '5 000,00 €'],
                ['Total de l’association', '5 000,00 €', '5 000,00 €'],
            ],
            self::rows($crawler),
        );
    }

    public function testItShowsTheEquipmentOfTheAssociationOnly(): void
    {
        $this->logInAdmin();
        EquipmentFactory::createOne([
            'category' => CategoryFactory::new(['association' => AssociationFactory::new(), 'processingMode' => ProcessingMode::Individual]),
            'name' => 'Voilier',
            'priceAtArrival' => 100_000,
        ]);

        $this->client->request('GET', $this->url());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('.empty', 'Aucun matériel compté pour le moment.');
        self::assertSelectorNotExists('table.valuation');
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

    private function url(): string
    {
        return '/'.$this->association->slug->value.'/materiel/valorisation';
    }

    /**
     * The texts of the cells of each row, with normal spaces instead of the non-breaking spaces of the amounts.
     *
     * @return list<list<string>>
     */
    private static function rows(Crawler $crawler): array
    {
        return $crawler->filter('table.valuation tbody tr, table.valuation tfoot tr')->each(
            static fn (Crawler $row): array => $row->filter('th, td')->each(
                static fn (Crawler $cell): string => str_replace(["\u{202f}", "\u{a0}"], ' ', $cell->text()),
            ),
        );
    }
}
