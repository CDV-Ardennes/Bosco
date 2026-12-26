<?php
declare(strict_types=1);

namespace App\Tests\Functional\Infrastructure\Controller\Admin;

use App\Application\AccessToken\IssuePersonalAccessToken;
use App\Domain\Model\Role;
use App\Domain\Model\User;
use App\Domain\Repository\PersonalAccessTokenRepository;
use App\Domain\Repository\UserRepository;
use App\Domain\ValueObject\Email;
use App\Infrastructure\DataFixtures\Factory\AssociationFactory;
use App\Infrastructure\DataFixtures\Factory\UserFactory;
use App\Tests\Support\FakeOidcProvider;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Mime\Email as MimeEmail;

/**
 * The super admins manage every user of the platform (ADR 0035).
 */
final class UsersTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private User $superAdmin;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        // One kernel for the whole test, so that the requests run in the transaction of the test.
        $this->client->disableReboot();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();
        $this->superAdmin = UserFactory::new()->superAdmin()->create(['email' => new Email('ada@example.com'), 'firstName' => 'Ada', 'lastName' => 'Lovelace']);
        $this->client->loginUser($this->superAdmin);
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testTheListShowsEveryUserWithASearchAndAFilter(): void
    {
        $sailing = AssociationFactory::createOne(['name' => 'Club de voile']);
        $sedan = AssociationFactory::createOne(['name' => 'USC Sedan']);
        $jane = UserFactory::new()->associationAdmin()->create(['association' => $sailing, 'email' => new Email('jane@example.com'), 'firstName' => 'Jane', 'lastName' => 'Doe']);
        $jane->recordLogin(null, null, new \DateTimeImmutable('2026-12-18 09:30:00'));
        UserFactory::createOne(['association' => $sedan, 'email' => new Email('paul@example.com'), 'firstName' => null, 'lastName' => null]);
        $this->em->flush();
        $janeRow = ['Jane Doe', 'jane@example.com', 'Club de voile', 'Administrateur', '18/12/2026 09:30'];
        $paulRow = ['paul@example.com', 'paul@example.com', 'USC Sedan', 'Membre', 'Jamais connecté'];

        $crawler = $this->client->request('GET', '/admin/utilisateurs');
        self::assertSame([$janeRow, ['Ada Lovelace', 'ada@example.com', 'Aucune', 'Super administrateur', 'Jamais connecté'], $paulRow], self::rows($crawler));
        self::assertSelectorExists('.sidebar a[href="/admin/utilisateurs"][aria-current=page]');

        // The browser sends the empty filter too.
        $crawler = $this->client->submitForm('Rechercher', ['q' => 'doe'], 'GET');
        self::assertSame([$janeRow], self::rows($crawler));
        self::assertInputValueSame('q', 'doe');

        $crawler = $this->client->submitForm('Rechercher', ['q' => '', 'association' => (string) $sedan->id], 'GET');
        self::assertSame([$paulRow], self::rows($crawler));
        self::assertSelectorTextSame('option[selected]', 'USC Sedan');

        $this->client->submitForm('Rechercher', ['q' => 'doe'], 'GET');
        self::assertSelectorTextSame('main .empty', 'Aucun utilisateur trouvé.');

        $this->client->request('GET', '/admin/utilisateurs?association=not-a-uuid');
        self::assertResponseStatusCodeSame(404);
    }

    public function testThePageLinksKeepTheFilters(): void
    {
        $association = AssociationFactory::createOne();
        UserFactory::createMany(26, static fn (int $i): array => ['association' => $association, 'lastName' => \sprintf('Dupont %02d', $i)]);

        $crawler = $this->client->request('GET', '/admin/utilisateurs', ['q' => 'dupont', 'association' => (string) $association->id]);
        self::assertCount(25, self::rows($crawler));

        $crawler = $this->client->clickLink('Suivant');
        self::assertCount(1, self::rows($crawler));
        self::assertInputValueSame('q', 'dupont');
        self::assertSelectorExists('option[selected][value="'.$association->id.'"]');

        $this->client->request('GET', '/admin/utilisateurs?page=9');
        self::assertResponseStatusCodeSame(404);
    }

    public function testASuperAdminAddsAnotherSuperAdmin(): void
    {
        $this->client->request('GET', '/admin/utilisateurs');
        $this->client->clickLink('Ajouter un super administrateur');
        $this->client->submitForm('Ajouter un super administrateur', ['user_email[email]' => 'Grace@Example.com']);

        self::assertResponseRedirects('/admin/utilisateurs', 303);
        $added = $this->findUser('grace@example.com');
        self::assertTrue($added?->isSuperAdmin());
        self::assertNull($added->association);
        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        \assert($email instanceof MimeEmail);
        self::assertEmailHeaderSame($email, 'Subject', 'Bienvenue dans Bosco');
        self::assertEmailTextBodyContains($email, 'Vous êtes super administrateur de Bosco.');
        self::assertEmailHtmlBodyContains($email, 'Vous êtes super administrateur de Bosco.');
        self::assertEmailTextBodyContains($email, 'http://localhost/login');

        $this->client->request('GET', '/admin/utilisateurs/new');
        $this->client->submitForm('Ajouter un super administrateur', ['user_email[email]' => 'grace@example.com']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main form', 'Cette adresse est déjà utilisée.');
    }

    public function testASuperAdminChangesTheRoleOfAMemberButKeepsAnAdmin(): void
    {
        $association = AssociationFactory::createOne();
        $admin = UserFactory::new()->associationAdmin()->create(['association' => $association, 'email' => new Email('lea@example.com')]);
        $member = UserFactory::createOne(['association' => $association, 'email' => new Email('jane@example.com')]);

        $crawler = $this->client->request('GET', '/admin/utilisateurs/'.$admin->id);
        self::assertSame(['ROLE_USER', 'ROLE_ASSOCIATION_ADMIN'], $crawler->filter('[name="member_role[role]"]')->each(static fn (Crawler $input): ?string => $input->attr('value')));
        $this->client->submitForm('Changer le rôle', ['member_role[role]' => 'ROLE_USER']);
        $this->client->followRedirect();
        self::assertSelectorTextSame('.flash-error', 'L’association doit garder au moins un administrateur.');
        $this->post('/admin/utilisateurs/'.$admin->id.'/delete');
        $this->client->followRedirect();
        self::assertSelectorTextSame('.flash-error', 'L’association doit garder au moins un administrateur.');

        $this->client->request('GET', '/admin/utilisateurs/'.$member->id);
        $this->client->submitForm('Changer le rôle', ['member_role[role]' => 'ROLE_ASSOCIATION_ADMIN']);
        self::assertResponseRedirects('/admin/utilisateurs/'.$member->id, 303);
        self::assertSame(Role::AssociationAdmin, $this->findUser('jane@example.com')?->role);

        $this->post('/admin/utilisateurs/'.$admin->id.'/delete');
        self::assertResponseRedirects('/admin/utilisateurs', 303);
        self::assertNull($this->findUser('lea@example.com'));
    }

    public function testNobodyBecomesASuperAdminWithTheRoleForm(): void
    {
        $member = UserFactory::createOne(['email' => new Email('jane@example.com')]);

        $this->client->request('POST', '/admin/utilisateurs/'.$member->id, ['member_role' => ['role' => 'ROLE_SUPER_ADMIN', '_token' => 'csrf-token']], server: ['HTTP_ORIGIN' => 'http://localhost']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(Role::User, $this->findUser('jane@example.com')?->role);
    }

    public function testAUserWhoseEmailChangedLogsInWithTheNewOneAndKeepsTheirTokens(): void
    {
        $coupee = FakeOidcProvider::replace(self::getContainer());
        $member = UserFactory::createOne(['association' => AssociationFactory::createOne(['name' => 'Club de voile']), 'email' => new Email('jane@example.com')]);
        \assert(null !== $member->association);
        $token = self::getContainer()->get(IssuePersonalAccessToken::class)($member, 'Chatbot', null)->token;

        $this->client->request('GET', '/admin/utilisateurs/'.$member->id);
        $this->client->submitForm('Changer l’adresse', ['user_email[email]' => 'jane.doe@example.com']);
        self::assertResponseRedirects('/admin/utilisateurs/'.$member->id, 303);
        self::assertNull($this->findUser('jane@example.com'));

        $this->client->restart();
        $coupee->logIn($this->client, 'jane@example.com');
        self::assertResponseRedirects('/connexion/echec');
        $this->client->restart();
        $coupee->logIn($this->client, 'jane.doe@example.com');
        self::assertResponseRedirects('/tableau-de-bord');
        $this->em->clear();
        $kept = self::getContainer()->get(PersonalAccessTokenRepository::class)->get($member->association->id, $token->id);
        self::assertSame('jane.doe@example.com', $kept->user->email->value);
    }

    public function testTheOpenSessionOfAUserWhoseEmailChangedEnds(): void
    {
        $member = UserFactory::createOne(['association' => AssociationFactory::createOne(['name' => 'Club de voile']), 'email' => new Email('jane@example.com')]);
        $this->client->loginUser($member);
        $this->client->request('GET', '/club-de-voile/tableau-de-bord');
        self::assertResponseIsSuccessful();

        $this->em->getConnection()->executeStatement("UPDATE app_user SET email = 'jane.doe@example.com' WHERE email = 'jane@example.com'");
        $this->em->clear();

        $this->client->request('GET', '/club-de-voile/tableau-de-bord');
        self::assertResponseRedirects('/login');
    }

    public function testTheEmailFormRefusesAUsedEmailAndAcceptsTheCurrentOne(): void
    {
        $member = UserFactory::createOne(['email' => new Email('jane@example.com')]);
        $this->client->request('GET', '/admin/utilisateurs/'.$member->id);

        $this->client->submitForm('Changer l’adresse', ['user_email[email]' => 'ada@example.com']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form[name=user_email]', 'Cette adresse est déjà utilisée.');

        $this->client->submitForm('Changer l’adresse', ['user_email[email]' => 'jane@example.com']);
        self::assertResponseStatusCodeSame(303);
    }

    public function testASuperAdminChangesTheirOwnEmailAndStaysLoggedIn(): void
    {
        $this->client->request('GET', '/admin/utilisateurs/'.$this->superAdmin->id);
        self::assertSelectorTextContains('main', 'À votre prochaine connexion, utilisez le compte Coupée de la nouvelle adresse.');
        self::assertSelectorNotExists('form[name=member_role]');

        $this->client->submitForm('Changer l’adresse', ['user_email[email]' => 'ada.lovelace@example.com']);
        $this->client->followRedirect();

        // They can correct a typing mistake before they log out.
        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('.flash-success', 'L’adresse e-mail est changée.');
        self::assertNotNull($this->findUser('ada.lovelace@example.com'));
    }

    public function testASuperAdminRemovesAnotherOneButNotThemself(): void
    {
        $other = UserFactory::new()->superAdmin()->create(['email' => new Email('grace@example.com'), 'firstName' => 'Grace', 'lastName' => 'Hopper']);

        $crawler = $this->client->request('GET', '/admin/utilisateurs/'.$other->id);
        self::assertSelectorTextSame('#remove-user h2', 'Retirer Grace Hopper de Bosco ?');
        $this->client->submit($crawler->filter('#remove-user form')->form());
        self::assertResponseRedirects('/admin/utilisateurs', 303);
        self::assertNull($this->findUser('grace@example.com'));

        $this->client->request('GET', '/admin/utilisateurs/'.$this->superAdmin->id);
        self::assertSelectorNotExists('#remove-user');
        $this->post('/admin/utilisateurs/'.$this->superAdmin->id.'/delete');
        $this->client->followRedirect();
        self::assertSelectorTextSame('.flash-error', 'Vous ne pouvez pas vous retirer vous-même.');
        self::assertNotNull($this->findUser('ada@example.com'));
    }

    public function testTheUsersOfTheDemoDoNotChange(): void
    {
        $member = UserFactory::createOne(['association' => AssociationFactory::createOne(['name' => 'Ski club de Lanildut']), 'email' => new Email('yann@example.com')]);

        $crawler = $this->client->request('GET', '/admin/utilisateurs/'.$member->id);
        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('main form'));

        foreach ([['member_role' => ['role' => 'ROLE_ASSOCIATION_ADMIN', '_token' => 'csrf-token']], ['user_email' => ['email' => 'a@example.com', '_token' => 'csrf-token']]] as $data) {
            $this->client->request('POST', '/admin/utilisateurs/'.$member->id, $data, server: ['HTTP_ORIGIN' => 'http://localhost']);
            self::assertResponseStatusCodeSame(403);
        }
        $this->post('/admin/utilisateurs/'.$member->id.'/delete');
        self::assertResponseStatusCodeSame(403);
        self::assertSame(Role::User, $this->findUser('yann@example.com')?->role);
    }

    private function post(string $url): void
    {
        $this->client->request('POST', $url, ['_token' => 'csrf-token'], server: ['HTTP_ORIGIN' => 'http://localhost']);
    }

    private function findUser(string $email): ?User
    {
        $this->em->clear();

        return self::getContainer()->get(UserRepository::class)->findByEmail(new Email($email));
    }

    /**
     * @return list<list<string>>
     */
    private static function rows(Crawler $crawler): array
    {
        return $crawler->filter('main table tbody tr')->each(static fn (Crawler $row): array => $row->filter('td')->each(static fn (Crawler $cell): string => $cell->text()));
    }
}
