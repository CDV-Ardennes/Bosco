<?php
declare(strict_types=1);

namespace App\Tests\Functional\Infrastructure\Controller\Admin;

use App\Domain\Model\Association;
use App\Domain\Model\User;
use App\Domain\Repository\UserRepository;
use App\Domain\ValueObject\Email;
use App\Infrastructure\DataFixtures\Factory\AssociationFactory;
use App\Infrastructure\DataFixtures\Factory\CategoryFactory;
use App\Infrastructure\DataFixtures\Factory\UserFactory;
use App\Tests\Support\FakeOidcProvider;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\SwitchUserToken;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;

/**
 * A super admin logs in as a user of an association (ADR 0036). DEMO_ASSOCIATION is "ski-club-de-lanildut" in the test
 * environment (.env.test).
 */
final class ImpersonationTest extends WebTestCase
{
    use ClockSensitiveTrait;

    private const string URL = '/admin/utilisateurs/impersonation';
    private const string BANNER = '.impersonation-banner';

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private Association $association;
    private User $superAdmin;
    private User $member;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        // One kernel for the whole test, so that the requests run in the transaction of the test.
        $this->client->disableReboot();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();
        $this->superAdmin = UserFactory::new()->superAdmin()->create(['email' => new Email('ada@example.com')]);
        $this->association = AssociationFactory::createOne(['name' => 'Club de voile', 'chatTokenQuota' => 1]);
        $this->member = UserFactory::createOne(['association' => $this->association, 'firstName' => 'Léa', 'lastName' => 'Morel']);
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testASuperAdminLogsInAsAMemberAndGoesBackToTheAdministration(): void
    {
        $this->client->loginUser($this->superAdmin);
        $this->client->request('GET', '/admin/utilisateurs/'.$this->member->id);
        self::assertSelectorNotExists(self::BANNER);

        $this->client->submitForm('Se connecter en tant que', serverParameters: ['HTTP_ORIGIN' => 'http://localhost']);

        self::assertResponseRedirects('/tableau-de-bord');
        $this->client->followRedirect();
        $this->client->followRedirect();
        self::assertSame('/club-de-voile/tableau-de-bord', $this->client->getRequest()->getPathInfo());
        self::assertSelectorTextSame(self::BANNER.' p', 'Vous êtes connecté en tant que Léa Morel.');

        // A page of the application, then a page with the public layout.
        foreach (['/club-de-voile/materiel', '/aide'] as $path) {
            $this->client->request('GET', $path);
            self::assertResponseIsSuccessful();
            self::assertSelectorCount(1, self::BANNER);
        }
        $this->client->request('GET', '/admin');
        self::assertResponseStatusCodeSame(403);

        $this->client->request('GET', '/aide');
        $this->client->submitForm('Revenir à l’administration', serverParameters: ['HTTP_ORIGIN' => 'http://localhost']);

        self::assertResponseRedirects('/admin');
        $this->client->followRedirect();
        self::assertSelectorTextSame('h1', 'Administration de la plateforme');
        self::assertSelectorNotExists(self::BANNER);
    }

    public function testAnImpersonatedAdminHasTheRightsOfAnAdmin(): void
    {
        $admin = UserFactory::new()->associationAdmin()->create(['association' => $this->association]);
        $this->impersonate($admin);

        $this->client->request('GET', '/club-de-voile/membres');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists(self::BANNER);
    }

    public function testSomeUsersCannotBeImpersonated(): void
    {
        $closed = AssociationFactory::createOne(['name' => 'USC Sedan']);
        $closed->deactivate();
        $refused = [
            'a super admin' => UserFactory::new()->superAdmin()->create(),
            'a user of a deactivated association' => UserFactory::createOne(['association' => $closed]),
            'a user of the demo' => UserFactory::new()->associationAdmin()->create(['association' => AssociationFactory::createOne(['name' => 'Ski club de Lanildut'])]),
        ];
        $this->em->flush();
        $this->client->loginUser($this->superAdmin);

        foreach ($refused as $who => $user) {
            $this->client->request('GET', '/admin/utilisateurs/'.$user->id);
            self::assertResponseIsSuccessful();
            self::assertSelectorNotExists('form[action="'.self::URL.'"]', $who);

            $this->switchTo($user->email->value);
            self::assertResponseStatusCodeSame(403, $who);
            $this->assertNoImpersonation();
        }

        $this->switchTo('nobody@example.com');
        self::assertResponseStatusCodeSame(403);
        self::assertSame([], $this->impersonationEntries());
    }

    public function testOnlyASuperAdminCanImpersonate(): void
    {
        $admin = UserFactory::new()->associationAdmin()->create(['association' => $this->association]);

        foreach ([$admin, UserFactory::createOne(['association' => $this->association])] as $user) {
            $this->client->loginUser($user);
            $this->switchTo($this->member->email->value);

            self::assertResponseStatusCodeSame(403);
            $this->assertNoImpersonation();
        }

        $this->client->restart();
        $this->switchTo($this->member->email->value);
        self::assertResponseRedirects('/login');
    }

    public function testAnotherSiteCannotStartAnImpersonation(): void
    {
        $this->client->loginUser($this->superAdmin);
        $email = $this->member->email->value;

        $this->client->request('POST', self::URL, ['_switch_user' => $email, '_csrf_token' => 'csrf-token'], server: ['HTTP_ORIGIN' => 'https://example.com']);
        self::assertResponseStatusCodeSame(403);
        $this->assertNoImpersonation();

        $this->client->request('GET', self::URL, ['_switch_user' => $email]);
        self::assertResponseStatusCodeSame(405);
        $this->client->request('GET', '/admin', ['_switch_user' => $email]);
        self::assertResponseIsSuccessful();
        $this->assertNoImpersonation();
    }

    public function testARequestWithoutAUserIsRefused(): void
    {
        $this->client->loginUser($this->superAdmin);

        $this->client->request('POST', self::URL);

        self::assertResponseStatusCodeSame(400);
    }

    public function testTheAuditLogKeepsTheSuperAdminNextToTheUser(): void
    {
        self::mockTime('2026-12-27 10:00:00');
        $category = CategoryFactory::createOne(['association' => $this->association, 'name' => 'Bateaux']);
        $this->impersonate($this->member);

        $this->client->request('GET', '/club-de-voile/categories/'.$category->id.'/edit');
        $this->client->submitForm('Enregistrer', ['category[name]' => 'Voiliers']);
        self::assertResponseStatusCodeSame(303);
        $this->switchTo('_exit');

        $entry = ['association_id' => (string) $this->association->id, 'actor_id' => (string) $this->member->id, 'occurred_at' => '2026-12-27 10:00:00'];
        self::assertSame([
            ['action' => 'user.impersonation_started', 'target_type' => 'user', 'target_id' => (string) $this->member->id, ...$entry],
            ['action' => 'category.changed', 'target_type' => 'category', 'target_id' => (string) $category->id, ...$entry],
            ['action' => 'user.impersonation_ended', 'target_type' => 'user', 'target_id' => (string) $this->member->id, ...$entry],
        ], $this->impersonationEntries());
    }

    public function testNoAccessTokenCanBeCreated(): void
    {
        $this->impersonate($this->member);

        $this->client->request('GET', '/club-de-voile/jetons');
        self::assertSelectorNotExists('a[href="/club-de-voile/jetons/new"]');
        self::assertSelectorTextContains('main', 'Vous ne pouvez pas créer de jeton d’accès au nom d’un autre utilisateur.');

        foreach (['GET', 'POST'] as $method) {
            $this->client->request($method, '/club-de-voile/jetons/new');
            self::assertResponseStatusCodeSame(403);
        }
    }

    public function testTheAssistantIsOff(): void
    {
        $chatTopic = '/users/'.$this->member->id.'/chat';
        $this->client->loginUser($this->member);
        $this->client->request('GET', '/club-de-voile/tableau-de-bord');
        self::assertSelectorExists('.chat');
        self::assertStringContainsString($chatTopic, $this->mercureGrants());

        $this->impersonate($this->member);

        $this->client->request('GET', '/club-de-voile/tableau-de-bord');
        self::assertSelectorNotExists('.chat');
        self::assertStringNotContainsString($chatTopic, $this->mercureGrants());
        $this->client->request('GET', '/club-de-voile/assistant/conversations');
        self::assertResponseStatusCodeSame(404);
        $this->client->request('POST', '/club-de-voile/assistant/messages');
        self::assertResponseStatusCodeSame(404);
    }

    public function testALogoutEndsTheImpersonationAndTheSessionOfCoupee(): void
    {
        $coupee = FakeOidcProvider::replace(self::getContainer());
        $coupee->logIn($this->client, $this->superAdmin->email->value);
        $idToken = $this->token()?->getAttribute('oidc_id_token');
        self::assertIsString($idToken);
        $this->switchTo($this->member->email->value);
        $this->client->request('GET', '/club-de-voile/tableau-de-bord');

        $this->client->submitForm('Se déconnecter');

        $location = (string) $this->client->getResponse()->headers->get('Location');
        self::assertStringStartsWith(FakeOidcProvider::ISSUER.'/protocol/openid-connect/logout?', $location);
        parse_str((string) parse_url($location, \PHP_URL_QUERY), $query);
        self::assertSame($idToken, $query['id_token_hint']);
        self::assertSame(['user.impersonation_started', 'user.impersonation_ended'], array_column($this->impersonationEntries(), 'action'));
        $this->client->request('GET', '/admin');
        self::assertResponseRedirects('/login');
    }

    public function testTheLastLoginAndTheNamesOfTheUserStay(): void
    {
        $lastLoginAt = $this->member->lastLoginAt;

        $this->impersonate($this->member);

        $this->em->clear();
        $member = self::getContainer()->get(UserRepository::class)->findByEmail($this->member->email);
        self::assertEquals($lastLoginAt, $member?->lastLoginAt);
        self::assertSame('Léa Morel', $member?->displayName());
    }

    private function impersonate(User $user): void
    {
        $this->client->loginUser($this->superAdmin);
        $this->switchTo($user->email->value);
        self::assertResponseRedirects('/tableau-de-bord');
        self::assertInstanceOf(SwitchUserToken::class, $this->token());
    }

    private function switchTo(string $identifier): void
    {
        $this->client->request('POST', self::URL, ['_switch_user' => $identifier, '_csrf_token' => 'csrf-token'], server: ['HTTP_ORIGIN' => 'http://localhost']);
    }

    private function assertNoImpersonation(): void
    {
        self::assertNotInstanceOf(SwitchUserToken::class, $this->token());
    }

    private function token(): ?TokenInterface
    {
        return self::getContainer()->get(TokenStorageInterface::class)->getToken();
    }

    /**
     * @return string the payload of the token in the cookie of the hub (ADR 0022)
     */
    private function mercureGrants(): string
    {
        foreach ($this->client->getResponse()->headers->getCookies() as $cookie) {
            if ('__Secure-mercure_access_token' === $cookie->getName()) {
                return stripslashes((string) base64_decode(strtr(explode('.', (string) $cookie->getValue())[1], '-_', '+/'), true));
            }
        }

        self::fail('The page sets no cookie for the hub.');
    }

    /**
     * @return list<array<string, mixed>> the entries that keep the super admin as the impersonator
     */
    private function impersonationEntries(): array
    {
        return $this->em->getConnection()->fetchAllAssociative(
            'SELECT action, target_type, target_id, association_id, actor_id, occurred_at FROM audit_log WHERE impersonator_id = :id ORDER BY id',
            ['id' => (string) $this->superAdmin->id],
        );
    }
}
