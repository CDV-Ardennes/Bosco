<?php
declare(strict_types=1);

namespace App\Tests\Functional\Infrastructure\Controller\Member;

use App\Domain\Model\Association;
use App\Domain\Model\Role;
use App\Domain\Model\User;
use App\Domain\Repository\UserRepository;
use App\Domain\ValueObject\Email;
use App\Infrastructure\DataFixtures\Factory\AssociationFactory;
use App\Infrastructure\DataFixtures\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Mime\Email as MimeEmail;

final class MembersTest extends WebTestCase
{
    use ClockSensitiveTrait;

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private Association $association;
    private User $admin;
    private User $member;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        // One kernel for the whole test, so that the requests run in the transaction of the test.
        $this->client->disableReboot();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();
        $this->association = AssociationFactory::createOne(['name' => 'Club de voile']);
        $this->admin = UserFactory::new()->associationAdmin()->create([
            'association' => $this->association,
            'email' => new Email('lea.martin@example.com'),
            'firstName' => 'Léa',
            'lastName' => 'Martin',
        ]);
        $this->member = UserFactory::createOne([
            'association' => $this->association,
            'email' => new Email('jane.doe@example.com'),
            'firstName' => 'Jane',
            'lastName' => 'Doe',
        ]);
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testAnAdminSeesTheMembersOfTheAssociation(): void
    {
        $this->admin->recordLogin('Léa', 'Martin', new \DateTimeImmutable('2026-12-18 09:30:00'));
        UserFactory::createOne(['association' => $this->association, 'email' => new Email('new@example.com'), 'firstName' => null, 'lastName' => null]);
        UserFactory::createOne(['association' => AssociationFactory::createOne(['name' => 'USC Sedan']), 'firstName' => 'Paul', 'lastName' => 'Autre']);
        $this->em->flush();
        $this->client->loginUser($this->admin);

        $crawler = $this->client->request('GET', '/club-de-voile/membres');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h1', 'Membres');
        self::assertSame(
            [
                ['Jane Doe', 'jane.doe@example.com', 'Membre', 'Jamais connecté'],
                ['Léa Martin', 'lea.martin@example.com', 'Administrateur', '18/12/2026 09:30'],
                ['new@example.com', 'new@example.com', 'Membre', 'Jamais connecté'],
            ],
            self::rows($crawler),
        );
        self::assertSelectorExists('.sidebar a[href="/club-de-voile/membres"][aria-current=page]');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function pages(): iterable
    {
        yield 'list' => ['GET', '/club-de-voile/membres'];
        yield 'add' => ['GET', '/club-de-voile/membres/new'];
        yield 'edit' => ['GET', '/club-de-voile/membres/{member}'];
        yield 'change the role' => ['POST', '/club-de-voile/membres/{member}'];
        yield 'remove' => ['POST', '/club-de-voile/membres/{member}/delete'];
    }

    #[DataProvider('pages')]
    public function testAMemberIsRefused(string $method, string $url): void
    {
        $this->client->loginUser($this->member);

        $this->client->request($method, $this->url($url));

        self::assertResponseStatusCodeSame(403);
    }

    #[DataProvider('pages')]
    public function testASuperAdminIsRefused(string $method, string $url): void
    {
        $this->client->loginUser(UserFactory::new()->superAdmin()->create());

        $this->client->request($method, $this->url($url));

        self::assertResponseStatusCodeSame(403);
    }

    #[DataProvider('pages')]
    public function testAnAdminOfAnotherAssociationIsRefused(string $method, string $url): void
    {
        $this->client->loginUser(UserFactory::new()->associationAdmin()->create(['association' => AssociationFactory::createOne(['name' => 'USC Sedan'])]));

        $this->client->request($method, $this->url($url));

        self::assertResponseStatusCodeSame(403);
    }

    public function testAMemberOfAnotherAssociationIsNotFound(): void
    {
        $other = UserFactory::createOne(['association' => AssociationFactory::createOne(['name' => 'USC Sedan'])]);
        $this->client->loginUser($this->admin);

        $this->client->request('GET', '/club-de-voile/membres/'.$other->id);

        self::assertResponseStatusCodeSame(404);
    }

    public function testAnAdminAddsAMemberWhoGetsTheWelcomeEmail(): void
    {
        $this->client->loginUser($this->admin);
        $this->client->request('GET', '/club-de-voile/membres');

        $this->client->clickLink('Ajouter un membre');
        self::assertCheckboxChecked('member[role]', 'ROLE_USER');
        $this->client->submitForm('Ajouter un membre', [
            'member[email]' => ' Paul.Petit@Example.com ',
            'member[role]' => 'ROLE_ASSOCIATION_ADMIN',
        ]);

        self::assertResponseRedirects('/club-de-voile/membres', 303);
        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        \assert($email instanceof MimeEmail);
        self::assertEmailAddressContains($email, 'To', 'paul.petit@example.com');
        self::assertEmailHeaderSame($email, 'Subject', 'Bienvenue dans Bosco, Club de voile');
        self::assertEmailTextBodyContains($email, 'Vous avez accès à Bosco pour Club de voile. Connectez-vous avec votre compte Coupée.');
        self::assertEmailTextBodyContains($email, 'http://localhost/login');
        self::assertEmailTextBodyContains($email, 'Créez-le avec l’adresse paul.petit@example.com');
        self::assertEmailHtmlBodyContains($email, 'href="http://localhost/login"');

        $crawler = $this->client->followRedirect();
        self::assertSelectorTextSame('.flash-success', 'Le membre est ajouté. Il a reçu un e-mail de bienvenue.');
        self::assertContains(['paul.petit@example.com', 'paul.petit@example.com', 'Administrateur', 'Jamais connecté'], self::rows($crawler));
        $added = $this->repository()->findByEmail(new Email('paul.petit@example.com'));
        self::assertNotNull($added);
        self::assertSame(Role::AssociationAdmin, $added->role);
        self::assertSame((string) $this->association->id, (string) $added->association?->id);
        self::assertNull($added->firstName);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function usedEmails(): iterable
    {
        yield 'this association' => ['jane.doe@example.com'];
        yield 'another association' => ['paul@usc-sedan.fr'];
        yield 'a super admin' => ['admin@bosco.fr'];
    }

    #[DataProvider('usedEmails')]
    public function testAnEmailThatIsAlreadyUsedIsRefusedWithTheSameMessage(string $email): void
    {
        UserFactory::createOne(['association' => AssociationFactory::createOne(['name' => 'USC Sedan']), 'email' => new Email('paul@usc-sedan.fr')]);
        UserFactory::new()->superAdmin()->create(['email' => new Email('admin@bosco.fr')]);
        $this->client->loginUser($this->admin);
        $this->client->request('GET', '/club-de-voile/membres/new');

        $this->client->submitForm('Ajouter un membre', ['member[email]' => strtoupper($email)]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main form', 'Cette adresse est déjà utilisée.');
        self::assertEmailCount(0);
    }

    public function testAnInvalidEmailIsRefused(): void
    {
        $this->client->loginUser($this->admin);
        $this->client->request('GET', '/club-de-voile/membres/new');

        $this->client->submitForm('Ajouter un membre', ['member[email]' => 'not-an-email']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main form', 'Adresse e-mail invalide.');
    }

    public function testAnAdminPromotesAndDemotesAMember(): void
    {
        $this->client->loginUser($this->admin);
        $this->client->request('GET', '/club-de-voile/membres');
        $this->client->clickLink('Jane Doe');
        self::assertSelectorTextSame('h1', 'Jane Doe');

        $this->client->submitForm('Changer le rôle', ['member_role[role]' => 'ROLE_ASSOCIATION_ADMIN']);

        self::assertResponseRedirects('/club-de-voile/membres/'.$this->member->id, 303);
        $this->client->followRedirect();
        self::assertSelectorTextSame('.flash-success', 'Le rôle est changé.');
        self::assertSame(Role::AssociationAdmin, $this->reload($this->member)->role);

        $this->client->submitForm('Changer le rôle', ['member_role[role]' => 'ROLE_USER']);

        self::assertSame(Role::User, $this->reload($this->member)->role);
    }

    public function testAnAdminCannotChangeTheirOwnRoleNorRemoveThemself(): void
    {
        UserFactory::new()->associationAdmin()->create(['association' => $this->association]);
        $this->client->loginUser($this->admin);

        $crawler = $this->client->request('GET', '/club-de-voile/membres/'.$this->admin->id);

        self::assertSelectorTextSame('main .help-text', 'Vous ne pouvez pas changer votre propre rôle, ni vous retirer de l’association.');
        self::assertCount(0, $crawler->filter('main form'));

        $this->client->request('POST', '/club-de-voile/membres/'.$this->admin->id, ['member_role' => ['role' => 'ROLE_USER', '_token' => 'csrf-token']], server: ['HTTP_ORIGIN' => 'http://localhost']);
        self::assertResponseRedirects();
        $this->client->followRedirect();
        self::assertSelectorTextSame('.flash-error', 'Vous ne pouvez pas changer votre propre rôle.');

        $this->client->request('POST', '/club-de-voile/membres/'.$this->admin->id.'/delete', ['_token' => 'csrf-token'], server: ['HTTP_ORIGIN' => 'http://localhost']);
        $this->client->followRedirect();
        self::assertSelectorTextSame('.flash-error', 'Vous ne pouvez pas vous retirer de l’association.');
        self::assertSame(Role::AssociationAdmin, $this->reload($this->admin)->role);
    }

    public function testAnAdminRemovesAMemberAfterAConfirmation(): void
    {
        $this->admin->recordLogin('Léa', 'Martin', new \DateTimeImmutable());
        $this->em->flush();
        $this->client->loginUser($this->admin);

        $crawler = $this->client->request('GET', '/club-de-voile/membres/'.$this->member->id);

        $opener = $crawler->filter('.danger-zone button');
        self::assertSame('button', $opener->attr('type'));
        self::assertSame('remove-member', $opener->attr('commandfor'));
        self::assertSame('show-modal', $opener->attr('command'));
        self::assertSelectorTextSame('#remove-member h2', 'Retirer Jane Doe de l’association ?');
        $this->client->submit($crawler->filter('#remove-member form')->form());

        self::assertResponseRedirects('/club-de-voile/membres', 303);
        $this->client->followRedirect();
        self::assertSelectorTextSame('.flash-success', 'Le membre est retiré de l’association.');
        self::assertNull($this->repository()->findByEmail(new Email('jane.doe@example.com')));
    }

    public function testTheDemoAdminSeesTheMembersButChangesNothing(): void
    {
        $demo = AssociationFactory::createOne(['name' => 'Ski club de Lanildut']);
        $demoAdmin = UserFactory::new()->associationAdmin()->create(['association' => $demo]);
        $demoMember = UserFactory::createOne(['association' => $demo]);
        $this->client->loginUser($demoAdmin);

        $crawler = $this->client->request('GET', '/ski-club-de-lanildut/membres');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'La démo n’ajoute, ne modifie et ne retire aucun membre.');
        self::assertCount(0, $crawler->filter('main a[href$="/membres/new"]'));

        $crawler = $this->client->request('GET', '/ski-club-de-lanildut/membres/'.$demoMember->id);
        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('main form'));
        self::assertCount(0, $crawler->filter('dialog'));

        $this->client->request('GET', '/ski-club-de-lanildut/membres/new');
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', '/ski-club-de-lanildut/membres/'.$demoMember->id, ['member_role' => ['role' => 'ROLE_ASSOCIATION_ADMIN', '_token' => 'csrf-token']], server: ['HTTP_ORIGIN' => 'http://localhost']);
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', '/ski-club-de-lanildut/membres/'.$demoMember->id.'/delete', ['_token' => 'csrf-token'], server: ['HTTP_ORIGIN' => 'http://localhost']);
        self::assertResponseStatusCodeSame(403);
        self::assertSame(Role::User, $this->reload($demoMember)->role);
    }

    public function testAUserWithoutANameShowsAsTheirEmailInTheUserMenu(): void
    {
        $admin = UserFactory::new()->associationAdmin()->create(['association' => $this->association, 'email' => new Email('sans.nom@example.com'), 'firstName' => null, 'lastName' => null]);
        $this->client->loginUser($admin);

        $this->client->request('GET', '/club-de-voile/membres');

        self::assertSelectorTextSame('.sidebar__user .sidebar__label', 'sans.nom@example.com');
        self::assertSelectorTextSame('.sidebar__user .user-badge', 'S');
    }

    private function url(string $url): string
    {
        return str_replace('{member}', (string) $this->member->id, $url);
    }

    private function repository(): UserRepository
    {
        return self::getContainer()->get(UserRepository::class);
    }

    private function reload(User $user): User
    {
        $this->em->clear();
        $loaded = $this->repository()->findByEmail($user->email);
        \assert(null !== $loaded);

        return $loaded;
    }

    /**
     * @return list<list<string>>
     */
    private static function rows(Crawler $crawler): array
    {
        return $crawler->filter('main table tbody tr')->each(static fn (Crawler $row): array => $row->filter('td')->each(static fn (Crawler $cell): string => trim((string) preg_replace('/\s+/', ' ', $cell->text()))));
    }
}
