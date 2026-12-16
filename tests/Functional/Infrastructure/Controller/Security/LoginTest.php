<?php
declare(strict_types=1);

namespace App\Tests\Functional\Infrastructure\Controller\Security;

use App\Domain\Model\Association;
use App\Domain\Model\User;
use App\Infrastructure\DataFixtures\Factory\AssociationFactory;
use App\Infrastructure\DataFixtures\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class LoginTest extends WebTestCase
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

    public function testItShowsTheLoginFormInFrench(): void
    {
        $this->client->request('GET', '/login');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h1', 'Connexion');
        self::assertSelectorTextSame('a.skip-link[href="#content"]', 'Aller au contenu');
        self::assertSelectorExists('main#content');
        self::assertSelectorTextSame('label[for="username"]', 'Adresse e-mail');
        self::assertSelectorTextSame('label[for="password"]', 'Mot de passe');
        self::assertSelectorTextSame('button[type="submit"]', 'Se connecter');
    }

    public function testItLinksToTheContactForm(): void
    {
        $crawler = $this->client->request('GET', '/login');

        self::assertSame('/contact?sujet=inscription', $crawler->filter('main')->selectLink('Contactez l’équipe de Bosco.')->attr('href'));
        self::assertSame('/contact', $crawler->filter('footer')->selectLink('Contact')->attr('href'));
        self::assertSelectorExists('footer a[href="https://github.com/CDV-Ardennes/Bosco"]');
    }

    public function testAMemberLandsOnTheDashboardOfTheirAssociation(): void
    {
        $member = $this->member();

        $this->logIn($member->email->value, UserFactory::DEFAULT_PASSWORD);

        self::assertResponseRedirects('/tableau-de-bord');
        $this->client->followRedirect();
        self::assertResponseRedirects('/club-de-voile/tableau-de-bord');
        $this->client->followRedirect();
        self::assertSelectorTextSame('h1', 'Club de voile');
        self::assertSame($member->email->value, $this->authenticatedUser()?->getUserIdentifier());
    }

    public function testASuperAdminLandsOnThePlatformDashboard(): void
    {
        $superAdmin = UserFactory::new()->superAdmin()->create();

        $this->logIn($superAdmin->email->value, UserFactory::DEFAULT_PASSWORD);
        $this->client->followRedirect();

        self::assertResponseRedirects('/admin');
        $this->client->followRedirect();
        self::assertSelectorTextSame('h1', 'Administration de la plateforme');
    }

    public function testItRejectsAWrongPasswordAndKeepsTheEmail(): void
    {
        $member = $this->member();

        $this->logIn($member->email->value, 'wrong password');

        self::assertResponseRedirects('/login');
        $this->client->followRedirect();
        self::assertSelectorTextSame('[role="alert"]', 'Identifiants invalides.');
        self::assertInputValueSame('_username', $member->email->value);
        self::assertNull($this->authenticatedUser());
    }

    public function testItRejectsAnUnknownEmail(): void
    {
        $this->logIn('nobody@example.com', 'password');
        $this->client->followRedirect();

        self::assertSelectorTextSame('[role="alert"]', 'Identifiants invalides.');
        self::assertNull($this->authenticatedUser());
    }

    public function testItThrottlesTheLoginAttemptsOfAnEmail(): void
    {
        $member = $this->member();

        for ($attempt = 1; $attempt <= 5; ++$attempt) {
            $this->logIn($member->email->value, 'wrong password');
        }
        $this->logIn($member->email->value, UserFactory::DEFAULT_PASSWORD);
        $this->client->followRedirect();

        self::assertSelectorTextContains('[role="alert"]', 'Plusieurs tentatives de connexion ont échoué');
        self::assertNull($this->authenticatedUser());
    }

    public function testAnAnonymousVisitorIsRedirectedToTheLoginPageThenBackToThePageAfterLogin(): void
    {
        $member = $this->member();

        $this->client->request('GET', '/club-de-voile/categories');
        self::assertResponseRedirects('/login');

        $this->logIn($member->email->value, UserFactory::DEFAULT_PASSWORD);
        self::assertResponseRedirects('http://localhost/club-de-voile/categories');
        $this->client->followRedirect();
        self::assertSelectorTextSame('h1', 'Catégories de matériel');
    }

    public function testALoggedInUserIsSentToTheirDashboardFromTheLoginPage(): void
    {
        $this->client->loginUser($this->member());

        $this->client->request('GET', '/login');

        self::assertResponseRedirects('/tableau-de-bord');
    }

    public function testAUserLogsOutFromTheSidebar(): void
    {
        $this->client->loginUser($this->member());
        $this->client->request('GET', '/club-de-voile/tableau-de-bord');

        $this->client->submitForm('Se déconnecter');

        self::assertResponseRedirects('/login');
        self::assertNull($this->authenticatedUser());
        $this->client->request('GET', '/club-de-voile/tableau-de-bord');
        self::assertResponseRedirects('/login');
    }

    private function member(): User
    {
        return UserFactory::createOne(['association' => $this->association]);
    }

    private function logIn(string $email, string $password): void
    {
        $this->client->request('GET', '/login');
        $this->client->submitForm('Se connecter', ['_username' => $email, '_password' => $password]);
    }

    private function authenticatedUser(): ?User
    {
        $user = self::getContainer()->get('security.token_storage')->getToken()?->getUser();
        \assert(null === $user || $user instanceof User);

        return $user;
    }
}
