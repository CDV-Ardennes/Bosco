<?php
declare(strict_types=1);

namespace App\Tests\Functional\Infrastructure\Controller\Demo;

use App\Domain\Model\Association;
use App\Domain\Model\User;
use App\Infrastructure\DataFixtures\Factory\AssociationFactory;
use App\Infrastructure\DataFixtures\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * The public demo (ADR 0032). DEMO_ASSOCIATION is "ski-club-de-lanildut" in the test environment (.env.test).
 */
final class DemoTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private Association $demo;
    private User $demoAdmin;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        // One kernel for the whole test, so that the requests run in the transaction of the test.
        $this->client->disableReboot();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();
        $this->demo = AssociationFactory::createOne(['name' => 'Ski club de Lanildut']);
        UserFactory::createOne(['association' => $this->demo]);
        $this->demoAdmin = UserFactory::new()->associationAdmin()->create(['association' => $this->demo]);
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testTheLandingPageHasTheDemoButton(): void
    {
        $crawler = $this->client->request('GET', '/');

        $form = $crawler->selectButton('Essayer la démo')->form();
        self::assertSame('POST', $form->getMethod());
        self::assertStringEndsWith('/demo', $form->getUri());
    }

    public function testTheDemoLogsTheVisitorInAsTheAdminOfTheDemoAssociation(): void
    {
        $this->client->request('POST', '/demo', ['_token' => 'csrf-token'], server: ['HTTP_ORIGIN' => 'http://localhost']);

        self::assertResponseRedirects('/ski-club-de-lanildut/tableau-de-bord', 303);
        self::assertSame($this->demoAdmin->email->value, $this->authenticatedUser()?->getUserIdentifier());
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('.demo-banner', 'Vous êtes dans la démo de Bosco. Les données sont remises à zéro chaque nuit.');
    }

    public function testAGetRequestLogsNobodyIn(): void
    {
        $this->client->request('GET', '/demo');

        self::assertResponseStatusCodeSame(405);
        self::assertNull($this->authenticatedUser());
    }

    public function testAWrongCsrfTokenLogsNobodyIn(): void
    {
        $this->client->request('POST', '/demo', ['_token' => 'wrong']);

        self::assertResponseStatusCodeSame(403);
        self::assertNull($this->authenticatedUser());
    }

    public function testTheBannerIsOnThePagesOfTheDemoAssociationOnly(): void
    {
        $this->client->loginUser($this->demoAdmin);
        $this->client->request('GET', '/ski-club-de-lanildut/materiel');
        self::assertSelectorExists('.demo-banner');

        $this->client->loginUser(UserFactory::createOne(['association' => AssociationFactory::createOne(['name' => 'Club de voile'])]));
        $this->client->request('GET', '/club-de-voile/materiel');
        self::assertSelectorNotExists('.demo-banner');
    }

    public function testTheDemoCannotCreateAnAccessToken(): void
    {
        $this->client->loginUser($this->demoAdmin);

        $this->client->request('GET', '/ski-club-de-lanildut/jetons');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('a[href="/ski-club-de-lanildut/jetons/new"]');

        $this->client->request('GET', '/ski-club-de-lanildut/jetons/new');
        self::assertResponseStatusCodeSame(403);
    }

    public function testAnotherAssociationCreatesAnAccessToken(): void
    {
        $this->client->loginUser(UserFactory::createOne(['association' => AssociationFactory::createOne(['name' => 'Club de voile'])]));

        $this->client->request('GET', '/club-de-voile/jetons');
        self::assertSelectorExists('a[href="/club-de-voile/jetons/new"]');

        $this->client->request('GET', '/club-de-voile/jetons/new');
        self::assertResponseIsSuccessful();
    }

    public function testTheDemoCannotReachThePlatformAdministration(): void
    {
        $this->client->loginUser($this->demoAdmin);

        $this->client->request('GET', '/admin');

        self::assertResponseStatusCodeSame(403);
    }

    public function testTheLogoutOfTheDemoGoesBackToTheLandingPage(): void
    {
        $this->client->loginUser($this->demoAdmin);
        $crawler = $this->client->request('GET', '/ski-club-de-lanildut/tableau-de-bord');

        $this->client->submit($crawler->filter('.sidebar__logout')->closest('form')?->form() ?? self::fail('No logout form.'));

        self::assertResponseRedirects('/');
    }

    public function testTheLogoutOfAnotherAssociationGoesToTheLoginPage(): void
    {
        $this->client->loginUser(UserFactory::createOne(['association' => AssociationFactory::createOne(['name' => 'Club de voile'])]));
        $crawler = $this->client->request('GET', '/club-de-voile/tableau-de-bord');

        $this->client->submit($crawler->filter('.sidebar__logout')->closest('form')?->form() ?? self::fail('No logout form.'));

        self::assertResponseRedirects('/login');
    }

    private function authenticatedUser(): ?User
    {
        $user = self::getContainer()->get(TokenStorageInterface::class)->getToken()?->getUser();

        return $user instanceof User ? $user : null;
    }
}
