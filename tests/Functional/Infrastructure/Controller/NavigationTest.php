<?php
declare(strict_types=1);

namespace App\Tests\Functional\Infrastructure\Controller;

use App\Domain\Model\Association;
use App\Domain\ValueObject\Email;
use App\Infrastructure\DataFixtures\Factory\AssociationFactory;
use App\Infrastructure\DataFixtures\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

final class NavigationTest extends WebTestCase
{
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

    public function testAMemberSeesTheTwoLevelsOfTheirAssociation(): void
    {
        $this->logInMember();

        $crawler = $this->client->request('GET', '/club-de-voile/tableau-de-bord');

        self::assertSame(
            [
                ['Tableau de bord', '/club-de-voile/tableau-de-bord'],
                ['Inventaire', [['Matériel', '/club-de-voile/materiel'], ['Catégories', '/club-de-voile/categories'], ['Signalements', '/club-de-voile/signalements']]],
                ['Jetons d’accès', '/club-de-voile/jetons'],
            ],
            $this->items($crawler),
        );
    }

    public function testAnAdminSeesTheMaintenanceTheValuationTheInventoryBookAndTheNotifications(): void
    {
        $this->client->loginUser(UserFactory::new()->associationAdmin()->create(['association' => $this->association]));

        $crawler = $this->client->request('GET', '/club-de-voile/tableau-de-bord');

        self::assertSame(
            [
                ['Tableau de bord', '/club-de-voile/tableau-de-bord'],
                ['Inventaire', [
                    ['Matériel', '/club-de-voile/materiel'],
                    ['Catégories', '/club-de-voile/categories'],
                    ['Signalements', '/club-de-voile/signalements'],
                    ['Maintenance', '/club-de-voile/maintenance'],
                    ['Valorisation', '/club-de-voile/materiel/valorisation'],
                    ['Livret d’inventaire', '/club-de-voile/livret-inventaire'],
                ]],
                ['Notifications', '/club-de-voile/notifications'],
                ['Jetons d’accès', '/club-de-voile/jetons'],
            ],
            $this->items($crawler),
        );
    }

    public function testTheValuationIsTheOnlyCurrentPageOnTheValuationScreen(): void
    {
        $this->client->loginUser(UserFactory::new()->associationAdmin()->create(['association' => $this->association]));

        $this->client->request('GET', '/club-de-voile/materiel/valorisation');

        self::assertSelectorCount(1, '.sidebar [aria-current="page"]');
        self::assertSelectorTextSame('.sidebar [aria-current="page"]', 'Valorisation');
    }

    /**
     * The inventory book is a PDF document, which the browser shows in a new tab (ADR 0032).
     */
    public function testTheInventoryBookOpensInANewTab(): void
    {
        $this->client->loginUser(UserFactory::new()->associationAdmin()->create(['association' => $this->association]));

        $crawler = $this->client->request('GET', '/club-de-voile/tableau-de-bord');

        self::assertSame('_blank', $crawler->filter('.sidebar')->selectLink('Livret d’inventaire')->attr('target'));
        self::assertCount(0, $crawler->filter('.sidebar a[target]:not([href="/club-de-voile/livret-inventaire"])'));
    }

    public function testItMarksTheCurrentPage(): void
    {
        $this->logInMember();

        $this->client->request('GET', '/club-de-voile/tableau-de-bord');
        self::assertSelectorTextSame('.sidebar [aria-current="page"]', 'Tableau de bord');

        $this->client->request('GET', '/club-de-voile/categories/new');
        self::assertSelectorTextSame('.sidebar [aria-current="page"]', 'Catégories');

        $this->client->request('GET', '/club-de-voile/materiel/new');
        self::assertSelectorTextSame('.sidebar [aria-current="page"]', 'Matériel');
    }

    public function testAGroupIsATitleThatLabelsItsLinks(): void
    {
        $this->logInMember();

        $crawler = $this->client->request('GET', '/club-de-voile/tableau-de-bord');

        // The links of a group are always in the page: no <details> folds them.
        self::assertSelectorNotExists('.sidebar details');
        $title = $crawler->filter('.sidebar__group h2.sidebar__group-label');
        self::assertSame('Inventaire', $title->text());
        self::assertSame($title->attr('id'), $crawler->filter('.sidebar__group ul')->attr('aria-labelledby'));
    }

    public function testASuperAdminSeesThePlatformItems(): void
    {
        $this->client->loginUser(UserFactory::new()->superAdmin()->create());

        $crawler = $this->client->request('GET', '/admin');

        self::assertSame(
            [
                ['Tableau de bord', '/admin'],
                ['Plateforme', [['Associations', '/admin/associations']]],
            ],
            $this->items($crawler),
        );
    }

    public function testTheFooterShowsTheMemberAndTheLogoutButton(): void
    {
        $this->logInMember();

        $this->client->request('GET', '/club-de-voile/tableau-de-bord');

        self::assertSelectorTextSame('.sidebar__footer .sidebar__user-name', 'Jeanne Martin');
        self::assertSelectorTextSame('.sidebar__footer .sidebar__user-email', 'jeanne@example.com');
        self::assertSelectorTextSame('.sidebar__footer .sidebar__user-context', 'Club de voile');
        self::assertSelectorTextSame('.sidebar__footer form[method="post"][action="/logout"] button', 'Se déconnecter');
    }

    public function testTheFooterShowsTheSuperAdmin(): void
    {
        $this->client->loginUser(UserFactory::new()->superAdmin()->create(['firstName' => 'Super', 'lastName' => 'Admin']));

        $this->client->request('GET', '/admin');

        self::assertSelectorTextSame('.sidebar__footer .sidebar__user-name', 'Super Admin');
        self::assertSelectorTextSame('.sidebar__footer .sidebar__user-context', 'Super administrateur');
        self::assertSelectorTextSame('.sidebar__footer form[action="/logout"] button', 'Se déconnecter');
    }

    public function testTheFooterOffersTheThreeThemes(): void
    {
        $this->logInMember();

        $crawler = $this->client->request('GET', '/club-de-voile/tableau-de-bord');

        $switch = $crawler->filter('.sidebar__footer fieldset.theme-switch');
        self::assertSame('theme', $switch->attr('data-controller'));
        // The theme controller shows the selector, so that it stays hidden without JavaScript.
        self::assertNotNull($switch->attr('hidden'));
        self::assertSame('Thème', $switch->filter('legend')->text());
        self::assertSame(
            [['Auto', 'auto'], ['Clair', 'light'], ['Sombre', 'dark']],
            $switch->filter('label')->each(static fn (Crawler $label): array => [
                $label->text(),
                (string) $label->filter('input[type="radio"][name="theme"]')->attr('value'),
            ]),
        );
    }

    public function testTheLayoutHasASkipLinkLandmarksAndATopBar(): void
    {
        $this->logInMember();

        $crawler = $this->client->request('GET', '/club-de-voile/tableau-de-bord');

        // The skip link is the first element of the body, so it is the first stop of the keyboard.
        $skipLink = $crawler->filter('body > *')->first();
        self::assertSame('a', $skipLink->nodeName());
        self::assertSame('#content', $skipLink->attr('href'));
        self::assertSame('Aller au contenu', $skipLink->text());
        self::assertSelectorCount(1, 'main#content[tabindex="-1"]');
        self::assertSelectorCount(1, 'h1');

        // On a phone, the menu button of the top bar opens the sidebar as a drawer (ADR 0025).
        $menu = $crawler->filter('header.topbar button.topbar__menu');
        self::assertSame('sidebar', $menu->attr('aria-controls'));
        self::assertSame('false', $menu->attr('aria-expanded'));
        self::assertSame('Menu', $menu->text());
        self::assertSelectorExists('aside#sidebar nav[aria-label="Navigation principale"]');
        self::assertSelectorTextSame('#sidebar .sidebar__close', 'Fermer le menu');

        // On a desktop, the collapse button folds the sidebar into a rail.
        $collapse = $crawler->filter('#sidebar .sidebar__collapse');
        self::assertSame('sidebar', $collapse->attr('aria-controls'));
        self::assertSame('Réduire le menu', $collapse->text());
    }

    public function testEachItemHasADecorativeIconAndItsLabelAsItsName(): void
    {
        $this->logInMember();

        $crawler = $this->client->request('GET', '/club-de-voile/tableau-de-bord');

        $links = $crawler->filter('.sidebar__link');
        self::assertGreaterThan(0, $links->count());
        $links->each(static function (Crawler $link): void {
            self::assertSame('true', $link->filter('svg')->attr('aria-hidden'));
            self::assertSame($link->text(), $link->filter('.sidebar__label')->text());
        });
        self::assertSame('true', $crawler->filter('.sidebar__logout svg')->attr('aria-hidden'));
    }

    private function logInMember(): void
    {
        $this->client->loginUser(UserFactory::createOne([
            'association' => $this->association,
            'email' => new Email('jeanne@example.com'),
            'firstName' => 'Jeanne',
            'lastName' => 'Martin',
        ]));
    }

    /**
     * @return list<array{string, string|list<array{string, string}>}>
     */
    private function items(Crawler $crawler): array
    {
        return $crawler->filter('.sidebar__nav > ul > li')->each(static function (Crawler $item): array {
            $title = $item->filter('.sidebar__group-label');
            if (0 === $title->count()) {
                return [$item->filter('a')->text(), (string) $item->filter('a')->attr('href')];
            }

            return [
                $title->text(),
                $item->filter('li a')->each(static fn (Crawler $link): array => [$link->text(), (string) $link->attr('href')]),
            ];
        });
    }
}
