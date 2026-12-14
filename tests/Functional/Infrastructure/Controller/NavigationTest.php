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
            ],
            $this->items($crawler),
        );
    }

    public function testItMarksTheCurrentPageAndOpensItsGroup(): void
    {
        $this->logInMember();

        $crawler = $this->client->request('GET', '/club-de-voile/tableau-de-bord');
        self::assertSelectorTextSame('.sidebar [aria-current="page"]', 'Tableau de bord');
        self::assertNull($crawler->filter('.sidebar .sidebar__group')->attr('open'));

        $crawler = $this->client->request('GET', '/club-de-voile/categories/new');
        self::assertSelectorTextSame('.sidebar [aria-current="page"]', 'Catégories');
        self::assertNotNull($crawler->filter('.sidebar .sidebar__group')->attr('open'));

        $this->client->request('GET', '/club-de-voile/materiel/new');
        self::assertSelectorTextSame('.sidebar [aria-current="page"]', 'Matériel');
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
            $group = $item->filter('details');
            if (0 === $group->count()) {
                return [$item->filter('a')->text(), (string) $item->filter('a')->attr('href')];
            }

            return [
                $group->filter('summary')->text(),
                $group->filter('li a')->each(static fn (Crawler $link): array => [$link->text(), (string) $link->attr('href')]),
            ];
        });
    }
}
