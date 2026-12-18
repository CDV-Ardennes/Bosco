<?php
declare(strict_types=1);

namespace App\Tests\Functional\Infrastructure\Controller\Security;

use App\Domain\Model\Association;
use App\Domain\Model\User;
use App\Domain\Repository\UserRepository;
use App\Infrastructure\DataFixtures\Factory\AssociationFactory;
use App\Infrastructure\DataFixtures\Factory\UserFactory;
use App\Tests\Support\FakeOidcProvider;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class LoginTest extends WebTestCase
{
    use ClockSensitiveTrait;

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private Association $association;
    private FakeOidcProvider $coupee;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        // One kernel for the whole test, so that the requests run in the transaction of the test.
        $this->client->disableReboot();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();
        $this->association = AssociationFactory::createOne(['name' => 'Club de voile']);
        $this->coupee = FakeOidcProvider::replace(self::getContainer());
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testTheLoginPageSendsTheVisitorToCoupee(): void
    {
        $this->client->request('GET', '/login');
        self::assertResponseRedirects('/oidc/start');
        $this->client->followRedirect();

        $query = $this->coupee->authorizationQuery($this->client);
        self::assertSame('code', $query['response_type']);
        self::assertSame('bosco', $query['client_id']);
        self::assertSame('http://localhost/oidc/check', $query['redirect_uri']);
        self::assertSame('openid email profile', $query['scope']);
        self::assertSame('S256', $query['code_challenge_method']);
        self::assertNotEmpty($query['state']);
        self::assertNotEmpty($query['nonce']);
    }

    public function testAMemberLandsOnTheDashboardOfTheirAssociation(): void
    {
        $member = $this->member();

        $this->coupee->logIn($this->client, $member->email->value);

        self::assertResponseRedirects('/tableau-de-bord');
        $this->client->followRedirect();
        self::assertResponseRedirects('/club-de-voile/tableau-de-bord');
        $this->client->followRedirect();
        self::assertSelectorTextSame('h1', 'Club de voile');
        self::assertSame($member->email->value, $this->authenticatedUser()?->getUserIdentifier());
    }

    public function testALoginCopiesTheNamesOfTheCoupeeAccountAndRecordsTheDate(): void
    {
        $clock = self::mockTime('2026-12-18 09:30:00');
        $member = UserFactory::createOne(['association' => $this->association, 'firstName' => null, 'lastName' => null]);

        $this->coupee->logIn($this->client, $member->email->value, ['given_name' => 'Jeanne', 'family_name' => 'Martin']);

        self::assertResponseRedirects('/tableau-de-bord');
        $loaded = $this->reload($member);
        self::assertSame('Jeanne', $loaded->firstName);
        self::assertSame('Martin', $loaded->lastName);
        self::assertEquals(new \DateTimeImmutable('2026-12-18 09:30:00'), $loaded->lastLoginAt);

        $clock->sleep(3600);
        $this->client->restart();
        $this->coupee->logIn($this->client, $member->email->value);

        $loaded = $this->reload($member);
        self::assertSame('Jeanne', $loaded->firstName, 'A login without the claims keeps the names.');
        self::assertEquals(new \DateTimeImmutable('2026-12-18 10:30:00'), $loaded->lastLoginAt);
    }

    public function testASuperAdminLandsOnThePlatformDashboard(): void
    {
        $superAdmin = UserFactory::new()->superAdmin()->create();

        $this->coupee->logIn($this->client, $superAdmin->email->value);
        $this->client->followRedirect();

        self::assertResponseRedirects('/admin');
        $this->client->followRedirect();
        self::assertSelectorTextSame('h1', 'Administration de la plateforme');
    }

    public function testAnAnonymousVisitorIsRedirectedToTheLoginPageThenBackToThePageAfterLogin(): void
    {
        $member = $this->member();

        $this->client->request('GET', '/club-de-voile/categories');
        self::assertResponseRedirects('/login');

        $this->coupee->logIn($this->client, $member->email->value);
        self::assertResponseRedirects('http://localhost/club-de-voile/categories');
        $this->client->followRedirect();
        self::assertSelectorTextSame('h1', 'Catégories de matériel');
    }

    public function testItTellsAPersonWithoutABoscoAccount(): void
    {
        $this->coupee->logIn($this->client, 'nobody@example.com');

        $this->assertLoginFailed('Aucun compte Bosco n’est lié à cette adresse e-mail.');
    }

    public function testAPersonWithoutABoscoAccountLogsOutOfCoupeeToUseAnotherAccount(): void
    {
        $this->coupee->logIn($this->client, 'nobody@example.com');
        $this->client->followRedirect();

        $this->client->submitForm('Se connecter avec un autre compte');

        $location = (string) $this->client->getResponse()->headers->get('Location');
        self::assertStringStartsWith(FakeOidcProvider::ISSUER.'/protocol/openid-connect/logout?', $location);
        parse_str((string) parse_url($location, \PHP_URL_QUERY), $query);
        self::assertSame('http://localhost/login', $query['post_logout_redirect_uri']);
        self::assertNotEmpty($query['id_token_hint']);

        // The ID token is used once: the page of a later failure doesn't offer to log out of Coupée again.
        $this->client->request('GET', '/connexion/echec');
        self::assertSelectorNotExists('form[action="/connexion/autre-compte"]');
    }

    public function testAnErrorOfTheFlowDoesNotOfferAnotherAccount(): void
    {
        $this->client->request('GET', '/login');
        $this->client->followRedirect();
        $this->client->request('GET', '/oidc/check', ['state' => 'another', 'code' => 'code']);
        $this->client->followRedirect();

        self::assertSelectorNotExists('form[action="/connexion/autre-compte"]');
        self::assertSelectorExists('form[action="/login"] button:contains("Réessayer")');
    }

    public function testItRefusesAnEmailThatCoupeeHasNotVerified(): void
    {
        $member = $this->member();

        $this->coupee->logIn($this->client, $member->email->value, ['email_verified' => false]);

        $this->assertLoginFailed('Votre adresse e-mail n’est pas encore vérifiée dans Coupée. Vérifiez-la, puis réessayez.');
    }

    public function testItRefusesACallbackWithAnotherState(): void
    {
        $this->client->request('GET', '/login');
        $this->client->followRedirect();

        $this->client->request('GET', '/oidc/check', ['state' => 'another', 'code' => 'code']);

        $this->assertLoginFailed('La connexion avec Coupée n’a pas abouti. Réessayez.');
    }

    public function testItShowsAGenericMessageWhenCoupeeReturnsAnError(): void
    {
        $this->client->request('GET', '/login');
        $this->client->followRedirect();
        $state = $this->coupee->authorizationQuery($this->client)['state'];

        $this->client->request('GET', '/oidc/check', ['state' => $state, 'error' => 'access_denied', 'error_description' => 'Refused']);

        $this->assertLoginFailed('La connexion avec Coupée n’a pas abouti. Réessayez.');
    }

    public function testTheFailurePageLinksToALoginAndToTheContactForm(): void
    {
        $crawler = $this->client->request('GET', '/connexion/echec');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h1', 'Connexion impossible');
        self::assertSelectorTextSame('a.skip-link[href="#content"]', 'Aller au contenu');
        self::assertSelectorExists('main#content');
        self::assertSame('/login', $crawler->filter('main')->selectButton('Réessayer')->form()->getFormNode()->getAttribute('action'));
        self::assertSame('/contact?sujet=inscription', $crawler->filter('main')->selectLink('Contactez l’équipe de Bosco.')->attr('href'));
        self::assertSame('/contact', $crawler->filter('footer')->selectLink('Contact')->attr('href'));
    }

    public function testALoggedInUserIsSentToTheirDashboardFromTheLoginPage(): void
    {
        $this->client->loginUser($this->member());

        $this->client->request('GET', '/login');

        self::assertResponseRedirects('/tableau-de-bord');
    }

    public function testAUserLogsOutOfBoscoAndOfCoupee(): void
    {
        $this->coupee->logIn($this->client, $this->member()->email->value);
        $this->client->request('GET', '/club-de-voile/tableau-de-bord');

        $this->client->submitForm('Se déconnecter');

        $location = (string) $this->client->getResponse()->headers->get('Location');
        self::assertStringStartsWith(FakeOidcProvider::ISSUER.'/protocol/openid-connect/logout?', $location);
        parse_str((string) parse_url($location, \PHP_URL_QUERY), $query);
        self::assertSame('http://localhost/', $query['post_logout_redirect_uri']);
        self::assertNotEmpty($query['id_token_hint']);
        self::assertNull($this->authenticatedUser());
        $this->client->request('GET', '/club-de-voile/tableau-de-bord');
        self::assertResponseRedirects('/login');
    }

    public function testTheDevLoginDoesNotExistInTests(): void
    {
        $this->client->request('GET', '/_dev/connexion/'.$this->member()->email->value);

        self::assertResponseStatusCodeSame(404);
    }

    private function assertLoginFailed(string $message): void
    {
        self::assertResponseRedirects('/connexion/echec');
        $this->client->followRedirect();
        self::assertSelectorTextSame('[role="alert"]', $message);
        self::assertNull($this->authenticatedUser());
    }

    private function member(): User
    {
        return UserFactory::createOne(['association' => $this->association]);
    }

    private function reload(User $user): User
    {
        $this->em->clear();
        $loaded = self::getContainer()->get(UserRepository::class)->findByEmail($user->email);
        \assert(null !== $loaded);

        return $loaded;
    }

    private function authenticatedUser(): ?User
    {
        $user = self::getContainer()->get('security.token_storage')->getToken()?->getUser();
        \assert(null === $user || $user instanceof User);

        return $user;
    }
}
