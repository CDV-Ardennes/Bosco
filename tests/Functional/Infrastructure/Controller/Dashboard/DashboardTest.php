<?php
declare(strict_types=1);

namespace App\Tests\Functional\Infrastructure\Controller\Dashboard;

use App\Domain\Model\Association;
use App\Domain\Model\EquipmentState;
use App\Domain\Model\Inventory;
use App\Domain\Model\ProcessingMode;
use App\Domain\Repository\InventoryRepository;
use App\Infrastructure\DataFixtures\Factory\AssociationFactory;
use App\Infrastructure\DataFixtures\Factory\CategoryFactory;
use App\Infrastructure\DataFixtures\Factory\EquipmentFactory;
use App\Infrastructure\DataFixtures\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class DashboardTest extends WebTestCase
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
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testMySpaceRedirectsAMemberToTheDashboardOfTheirAssociation(): void
    {
        $this->client->loginUser(UserFactory::createOne(['association' => $this->association]));

        $this->client->request('GET', '/tableau-de-bord');

        self::assertResponseRedirects('/club-de-voile/tableau-de-bord');
    }

    public function testItShowsTheAssociationWithoutAnAction(): void
    {
        self::mockTime('2026-12-11 09:00:00');
        $this->client->loginUser(UserFactory::createOne(['association' => $this->association, 'firstName' => 'Jeanne']));

        $crawler = $this->client->request('GET', '/club-de-voile/tableau-de-bord');

        self::assertResponseIsSuccessful();
        self::assertPageTitleSame('Tableau de bord | Club de voile');
        self::assertSelectorTextSame('h1', 'Club de voile');
        self::assertSelectorTextContains('main', 'Bonjour Jeanne.');
        self::assertSelectorTextContains('.page-header__context', 'Vendredi 11 décembre');
        self::assertSelectorNotExists('.page-header .actions');
        self::assertSelectorNotExists('main .results');
    }

    public function testItShowsEachCategoryOfTheAssociationAsAPlainBib(): void
    {
        CategoryFactory::createOne(['association' => $this->association, 'name' => 'Optimist', 'processingMode' => ProcessingMode::Pooled]);
        CategoryFactory::createOne(['association' => $this->association, 'name' => 'Minibus', 'processingMode' => ProcessingMode::Individual]);
        CategoryFactory::createOne(['association' => AssociationFactory::createOne(), 'name' => 'Skis']);
        $this->client->loginUser(UserFactory::createOne(['association' => $this->association]));

        $crawler = $this->client->request('GET', '/club-de-voile/tableau-de-bord');

        self::assertSame(
            [['1', 'Minibus', '/club-de-voile/categories/'], ['2', 'Optimist', '/club-de-voile/categories/']],
            $crawler->filter('.category-bibs .bib')->each(static fn ($bib): array => [
                $bib->filter('.bib__number')->text(),
                $bib->filter('.bib__title')->text(),
                substr((string) $bib->filter('a')->attr('href'), 0, 26),
            ]),
        );
        // The processing mode is on the category page, not on the dashboard.
        self::assertSelectorNotExists('.category-bibs .bib__band');
    }

    public function testItListsTheSessionsInProgressWithTheirDraftsAndRemainingUnits(): void
    {
        $category = CategoryFactory::createOne(['association' => $this->association, 'processingMode' => ProcessingMode::Pooled]);
        $equipment = EquipmentFactory::createOne(['category' => $category, 'name' => 'Gilets', 'unitLabels' => ['M1', 'M2', 'M3']]);
        $user = UserFactory::createOne(['association' => $this->association]);
        self::mockTime('2026-12-11 09:00:00');
        $inventory = Inventory::start($equipment, $user);
        [$m1] = $equipment->units();
        $inventory->recordSheet($m1, null, EquipmentState::InService, null, $user);
        self::getContainer()->get(InventoryRepository::class)->save($inventory);
        $closed = Inventory::start(EquipmentFactory::createOne(['category' => $category, 'name' => 'Bouées', 'unitLabels' => ['B1']]), $user);
        $closed->close(null);
        self::getContainer()->get(InventoryRepository::class)->save($closed);
        $this->client->loginUser($user);

        $crawler = $this->client->request('GET', '/club-de-voile/tableau-de-bord');

        self::assertSame(
            [['Gilets', 'Commencé le 11/12/2026 · 1 brouillon · 2 unités à inventorier', '/club-de-voile/materiel/'.$equipment->id.'/inventaires/'.$inventory->id]],
            $crawler->filter('#live-dashboard-sessions li')->each(static fn ($session): array => [
                $session->filter('.results__name')->text(),
                $session->filter('.results__detail')->text(),
                $session->filter('a')->attr('href'),
            ]),
        );
    }

    public function testItSaysWhenNoSessionIsInProgress(): void
    {
        $this->client->loginUser(UserFactory::createOne(['association' => $this->association]));

        $this->client->request('GET', '/club-de-voile/tableau-de-bord');

        self::assertSelectorTextSame('#live-dashboard-sessions .empty', 'Aucun inventaire en cours.');
    }

    public function testItInvitesToCreateTheFirstCategory(): void
    {
        $this->client->loginUser(UserFactory::createOne(['association' => $this->association]));

        $crawler = $this->client->request('GET', '/club-de-voile/tableau-de-bord');

        self::assertSelectorTextContains('.category-bibs', 'Aucune catégorie pour le moment.');
        self::assertSame('/club-de-voile/categories/new', $crawler->filter('.category-bibs a')->attr('href'));
    }
}
