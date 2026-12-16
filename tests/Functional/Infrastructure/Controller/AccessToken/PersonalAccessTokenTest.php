<?php
declare(strict_types=1);

namespace App\Tests\Functional\Infrastructure\Controller\AccessToken;

use App\Application\AccessToken\IssuePersonalAccessToken;
use App\Domain\Model\Association;
use App\Domain\Model\PersonalAccessToken;
use App\Domain\Model\User;
use App\Domain\Repository\PersonalAccessTokenRepository;
use App\Infrastructure\DataFixtures\Factory\AssociationFactory;
use App\Infrastructure\DataFixtures\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;

final class PersonalAccessTokenTest extends WebTestCase
{
    use ClockSensitiveTrait;

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private Association $association;
    private User $member;
    private User $admin;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        // One kernel for the whole test, so that the requests run in the transaction of the test.
        $this->client->disableReboot();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();
        $this->association = AssociationFactory::createOne(['name' => 'Club de voile']);
        $this->member = UserFactory::createOne(['association' => $this->association, 'firstName' => 'Jane', 'lastName' => 'Doe']);
        $this->admin = UserFactory::new()->associationAdmin()->create(['association' => $this->association, 'firstName' => 'Léa', 'lastName' => 'Martin']);
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testAMemberCreatesATokenAndSeesTheSecretOnce(): void
    {
        self::mockTime('2026-12-14 10:00:00');
        $this->client->loginUser($this->member);

        $this->client->request('GET', '/club-de-voile/jetons');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.empty', 'Vous n’avez aucun jeton d’accès.');
        // The access tokens are in the user menu: the user button and the link of the menu are current.
        self::assertSelectorExists('.sidebar__user[aria-current=page]');
        self::assertSelectorExists('#user-menu a[href="/club-de-voile/jetons"][aria-current=page]');
        self::assertSelectorNotExists('.sidebar__nav a[href="/club-de-voile/jetons"]');
        $this->client->clickLink('Créer un jeton');
        $crawler = $this->client->submitForm('Créer un jeton', [
            'personal_access_token[label]' => 'Chatbot',
            'personal_access_token[lifetime]' => '30',
        ]);

        self::assertResponseStatusCodeSame(201);
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));
        $secret = (string) $crawler->filter('#access-token-secret')->attr('value');
        self::assertStringStartsWith(IssuePersonalAccessToken::PREFIX, $secret);
        self::assertSame('http://localhost/mcp', $crawler->filter('#access-token-url')->attr('value'));
        $token = $this->repository()->findByHash(PersonalAccessToken::hash($secret));
        self::assertNotNull($token);
        self::assertSame('Chatbot', $token->label);
        self::assertEquals(new \DateTimeImmutable('2027-01-13 10:00:00'), $token->expiresAt);

        $crawler = $this->client->request('GET', '/club-de-voile/jetons');
        self::assertStringNotContainsString($secret, (string) $this->client->getResponse()->getContent());
        self::assertSame([['Chatbot', '14/12/2026', 'Jamais utilisé', '13/01/2027', 'Actif Révoquer']], self::rows($crawler->filter('main table')->first()));
    }

    public function testTheLabelIsRequired(): void
    {
        $this->client->loginUser($this->member);
        $this->client->request('GET', '/club-de-voile/jetons/new');

        $this->client->submitForm('Créer un jeton', ['personal_access_token[label]' => ' ']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([], $this->repository()->listByAssociation($this->association->id));
    }

    public function testAMemberRevokesTheirToken(): void
    {
        $this->issue($this->member, 'Chatbot');
        $this->client->loginUser($this->member);
        $this->client->request('GET', '/club-de-voile/jetons');

        $this->client->submitForm('Révoquer');

        self::assertResponseRedirects('/club-de-voile/jetons');
        $crawler = $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-success', 'Le jeton d’accès a été révoqué.');
        self::assertSame('Révoqué', trim($crawler->filter('main table tbody td')->last()->text()));
    }

    public function testAMemberSeesOnlyTheirTokensAndAnAdminSeesEveryTokenOfTheAssociation(): void
    {
        $this->issue($this->member, 'Chatbot de Jane');
        $this->issue($this->admin, 'Chatbot de Léa');
        $this->issue(UserFactory::createOne(), 'Ailleurs');

        $this->client->loginUser($this->member);
        $crawler = $this->client->request('GET', '/club-de-voile/jetons');
        self::assertCount(1, $crawler->filter('main table'));
        self::assertSame('Chatbot de Jane', $crawler->filter('main table tbody td')->first()->text());

        $this->client->loginUser($this->admin);
        $crawler = $this->client->request('GET', '/club-de-voile/jetons');
        self::assertSelectorTextSame('main h2', 'Jetons de l’association');
        $owners = $crawler->filter('main section table tbody tr')->each(static fn (Crawler $row): string => $row->filter('td')->eq(0)->text().' / '.$row->filter('td')->eq(1)->text());
        self::assertEqualsCanonicalizing(['Jane Doe / Chatbot de Jane', 'Léa Martin / Chatbot de Léa'], $owners);
    }

    public function testAnAdminRevokesTheTokenOfAMember(): void
    {
        $token = $this->issue($this->member, 'Chatbot');
        $this->client->loginUser($this->admin);
        $crawler = $this->client->request('GET', '/club-de-voile/jetons');

        $this->client->submit($crawler->filter('main section form')->form());

        self::assertResponseRedirects('/club-de-voile/jetons');
        self::assertTrue($this->reloaded($token)->isRevoked());
    }

    public function testAMemberCannotRevokeTheTokenOfAnotherMember(): void
    {
        $token = $this->issue($this->admin, 'Chatbot');
        $this->issue($this->member, 'Mine');
        $this->client->loginUser($this->member);
        $crawler = $this->client->request('GET', '/club-de-voile/jetons');

        $this->client->request('POST', '/club-de-voile/jetons/'.$token->id.'/revoquer', ['_token' => $crawler->filter('main form input[name=_token]')->attr('value')]);

        self::assertResponseStatusCodeSame(403);
        self::assertFalse($this->reloaded($token)->isRevoked());
    }

    public function testATokenOfAnotherAssociationIsNotFound(): void
    {
        $other = $this->issue(UserFactory::createOne(), 'Ailleurs');
        $this->issue($this->admin, 'Mine');
        $this->client->loginUser($this->admin);
        $crawler = $this->client->request('GET', '/club-de-voile/jetons');

        $this->client->request('POST', '/club-de-voile/jetons/'.$other->id.'/revoquer', ['_token' => $crawler->filter('main form input[name=_token]')->attr('value')]);

        self::assertResponseStatusCodeSame(404);
    }

    public function testAMemberOfAnotherAssociationIsDenied(): void
    {
        $this->client->loginUser(UserFactory::createOne(['association' => AssociationFactory::createOne(['name' => 'Club de tennis'])]));

        $this->client->request('GET', '/club-de-voile/jetons');

        self::assertResponseStatusCodeSame(403);
    }

    private function issue(User $user, string $label): PersonalAccessToken
    {
        return self::getContainer()->get(IssuePersonalAccessToken::class)($user, $label, null)->token;
    }

    private function repository(): PersonalAccessTokenRepository
    {
        return self::getContainer()->get(PersonalAccessTokenRepository::class);
    }

    private function reloaded(PersonalAccessToken $token): PersonalAccessToken
    {
        $this->em->clear();

        return $this->repository()->get($token->association->id, $token->id);
    }

    /**
     * @return list<list<string>>
     */
    private static function rows(Crawler $table): array
    {
        return $table->filter('tbody tr')->each(static fn (Crawler $row): array => $row->filter('td')->each(static fn (Crawler $cell): string => trim((string) preg_replace('/\s+/', ' ', $cell->text()))));
    }
}
