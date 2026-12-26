<?php
declare(strict_types=1);

namespace App\Tests\Functional\Infrastructure\Controller\Admin;

use App\Domain\Model\Association;
use App\Domain\Model\Role;
use App\Domain\Model\User;
use App\Domain\Repository\AssociationRepository;
use App\Domain\Repository\UserRepository;
use App\Domain\ValueObject\Email;
use App\Domain\ValueObject\Rna;
use App\Domain\ValueObject\Siret;
use App\Domain\ValueObject\Slug;
use App\Infrastructure\DataFixtures\Factory\AssociationFactory;
use App\Infrastructure\DataFixtures\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Mime\Email as MimeEmail;

/**
 * The super admins create, edit, deactivate and reactivate the associations (ADR 0035). DeactivatedAssociationTest
 * checks what a deactivation closes.
 */
final class AssociationsTest extends WebTestCase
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

    public function testTheListShowsTheUsersAndTheStatusOfEachAssociation(): void
    {
        $sailing = AssociationFactory::createOne(['name' => 'Club de voile']);
        UserFactory::createMany(2, ['association' => $sailing]);
        AssociationFactory::createOne(['name' => 'USC Sedan'])->deactivate();
        $this->em->flush();

        $crawler = $this->client->request('GET', '/admin/associations');

        self::assertSame(
            [['Club de voile', 'club-de-voile', 'Active', '2'], ['USC Sedan', 'usc-sedan', 'Désactivée', '0']],
            array_map(static fn (array $row): array => \array_slice($row, 0, 4), self::rows($crawler)),
        );
        $this->client->clickLink('Club de voile');
        self::assertRouteSame('admin_association_show', ['id' => (string) $sailing->id]);
    }

    public function testASuperAdminCreatesAnAssociationWithItsFirstAdmin(): void
    {
        $this->client->request('GET', '/admin/associations');
        $this->client->clickLink('Nouvelle association');
        $this->client->submitForm('Créer l’association', [
            'association[name]' => ' Cercle de voile des Vieilles-Forges ',
            'association[slug]' => 'cvvf',
            'association[rna]' => 'w081234567',
            'association[siret]' => '732 829 320 00074',
            'association[adminEmail]' => 'Lea.Martin@Example.com',
        ]);

        $association = $this->findAssociation('cvvf');
        self::assertResponseRedirects('/admin/associations/'.$association->id, 303);
        self::assertSame('Cercle de voile des Vieilles-Forges', $association->name);
        self::assertSame('W081234567', $association->rna?->value);
        self::assertSame('73282932000074', $association->siret?->value);
        $admin = $this->findUser('lea.martin@example.com');
        self::assertSame(Role::AssociationAdmin, $admin?->role);
        self::assertSame((string) $association->id, (string) $admin->association?->id);

        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        \assert($email instanceof MimeEmail);
        self::assertEmailAddressContains($email, 'To', 'lea.martin@example.com');
        self::assertEmailHeaderSame($email, 'Subject', 'Bienvenue dans Bosco, Cercle de voile des Vieilles-Forges');

        $crawler = $this->client->followRedirect();
        self::assertSelectorTextSame('.flash-success', 'L’association est créée. Son administrateur a reçu un e-mail de bienvenue.');
        self::assertSelectorTextSame('h1', 'Cercle de voile des Vieilles-Forges');
        self::assertSame([['lea.martin@example.com', 'lea.martin@example.com', 'Administrateur', 'Jamais connecté']], self::rows($crawler));

        // The new admin manages the members of their association.
        $this->client->loginUser($admin);
        $this->client->request('GET', '/cvvf/membres/new');
        self::assertResponseIsSuccessful();
    }

    public function testAnEmptySlugIsGeneratedFromTheName(): void
    {
        $this->client->request('GET', '/admin/associations/new');
        $this->client->submitForm('Créer l’association', ['association[name]' => 'Contact', 'association[adminEmail]' => 'lea@example.com']);

        self::assertResponseStatusCodeSame(303);
        self::assertSame('Contact', $this->findAssociation('contact-2')->name);
    }

    #[TestWith(['name', ' ', 'Cette valeur ne doit pas être vide.'])]
    #[TestWith(['slug', 'club-de-voile', 'Une autre association a déjà cet identifiant.'])]
    #[TestWith(['slug', 'admin', 'Bosco utilise déjà cet identifiant. Choisissez-en un autre.'])]
    #[TestWith(['slug', 'Pas un slug', 'Identifiant d’URL invalide.'])]
    #[TestWith(['rna', 'W751234567', 'Une autre association a déjà ce numéro RNA.'])]
    #[TestWith(['rna', '123', 'Numéro RNA invalide.'])]
    #[TestWith(['siret', '73282932000074', 'Une autre association a déjà ce numéro SIRET.'])]
    #[TestWith(['siret', '123', 'Numéro SIRET invalide.'])]
    #[TestWith(['adminEmail', 'JANE@example.com', 'Cette adresse est déjà utilisée.'])]
    #[TestWith(['adminEmail', 'not-an-email', 'Adresse e-mail invalide.'])]
    #[TestWith(['adminEmail', '', 'Cette valeur ne doit pas être vide.'])]
    public function testAnInvalidFieldSavesNothing(string $field, string $value, string $message): void
    {
        $existing = AssociationFactory::createOne(['name' => 'Club de voile', 'rna' => new Rna('W751234567'), 'siret' => new Siret('73282932000074')]);
        UserFactory::createOne(['association' => $existing, 'email' => new Email('jane@example.com')]);
        // The numbers and the emails stay taken in a deactivated association.
        $existing->deactivate();
        $this->em->flush();
        $this->client->request('GET', '/admin/associations/new');

        $crawler = $this->client->submitForm('Créer l’association', ['association' => [$field => $value] + ['name' => 'USC Sedan', 'slug' => 'usc', 'adminEmail' => 'paul@example.com']]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame($message, $crawler->filter('#association_'.$field)->closest('.field')?->filter('.field__errors')->text());
        self::assertEmailCount(0);
        self::assertCount(1, self::getContainer()->get(AssociationRepository::class)->listAll());
        self::assertNull($this->findUser('paul@example.com'));
    }

    public function testASuperAdminEditsAnAssociationButNotItsSlug(): void
    {
        $association = AssociationFactory::createOne(['name' => 'Club de voile', 'rna' => new Rna('W751234567')]);
        $this->client->request('GET', '/admin/associations/'.$association->id);
        $crawler = $this->client->clickLink('Modifier');
        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('[name$="[slug]"]'));
        self::assertSelectorTextContains('main', 'Identifiant : club-de-voile.');

        $this->client->submitForm('Enregistrer', ['association_edit[name]' => 'Cercle nautique', 'association_edit[siret]' => '73282932000074']);

        self::assertResponseRedirects('/admin/associations/'.$association->id, 303);
        $edited = $this->findAssociation('club-de-voile');
        self::assertSame('Cercle nautique', $edited->name);
        self::assertSame('W751234567', $edited->rna?->value, 'The association keeps its own number.');
        self::assertSame('73282932000074', $edited->siret?->value);
    }

    public function testTheNumberOfAnotherAssociationIsRefusedInTheEditForm(): void
    {
        AssociationFactory::createOne(['rna' => new Rna('W751234567')]);
        $association = AssociationFactory::createOne(['name' => 'Club de voile']);
        $this->client->request('GET', '/admin/associations/'.$association->id.'/edit');

        $this->client->submitForm('Enregistrer', ['association_edit[rna]' => 'W751234567']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main form', 'Une autre association a déjà ce numéro RNA.');
        self::assertNull($this->findAssociation('club-de-voile')->rna);
    }

    public function testASuperAdminDeactivatesAnAssociationAfterAConfirmationThenReactivatesIt(): void
    {
        $association = AssociationFactory::createOne(['name' => 'Club de voile']);
        UserFactory::createOne(['association' => $association]);

        $crawler = $this->client->request('GET', '/admin/associations/'.$association->id);
        $opener = $crawler->filter('.danger-zone button');
        self::assertSame('deactivate-association', $opener->attr('commandfor'));
        self::assertSame('show-modal', $opener->attr('command'));
        self::assertSelectorTextSame('#deactivate-association h2', 'Désactiver Club de voile ?');
        $this->client->submit($crawler->filter('#deactivate-association form')->form());

        self::assertResponseRedirects('/admin/associations/'.$association->id, 303);
        self::assertFalse($this->findAssociation('club-de-voile')->isActive());
        $crawler = $this->client->followRedirect();
        self::assertSelectorTextContains('main dl', 'Désactivée');
        self::assertCount(1, self::rows($crawler), 'The super admin still sees the users.');
        self::assertCount(0, $crawler->filter('main a[href$="/membres/new"]'));
        self::assertSelectorTextContains('main', 'Réactivez l’association pour ajouter un membre.');

        $this->client->submitForm('Réactiver l’association');

        self::assertResponseRedirects('/admin/associations/'.$association->id, 303);
        self::assertTrue($this->findAssociation('club-de-voile')->isActive());
    }

    public function testASuperAdminAddsAMemberToAnActiveAssociationOnly(): void
    {
        $association = AssociationFactory::createOne(['name' => 'Club de voile']);
        $this->client->request('GET', '/admin/associations/'.$association->id);
        $this->client->clickLink('Ajouter un membre');
        $this->client->submitForm('Ajouter un membre', ['member[email]' => 'paul@example.com', 'member[role]' => 'ROLE_ASSOCIATION_ADMIN']);

        self::assertResponseRedirects('/admin/associations/'.$association->id, 303);
        self::assertEmailCount(1);
        self::assertSame(Role::AssociationAdmin, $this->findUser('paul@example.com')?->role);

        $this->findAssociation('club-de-voile')->deactivate();
        $this->em->flush();
        $this->client->request('GET', '/admin/associations/'.$association->id.'/membres/new');
        self::assertResponseStatusCodeSame(403);
    }

    public function testTheDemoChangesNothingButItsChatQuota(): void
    {
        $demo = AssociationFactory::createOne(['name' => 'Ski club de Lanildut']);
        $url = '/admin/associations/'.$demo->id;

        $crawler = $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'C’est l’association de la démo');
        self::assertCount(0, $crawler->filter('main form'));
        self::assertCount(0, $crawler->filter('main a[href$="/edit"], main a[href$="/new"]'));

        foreach (['/edit', '/membres/new'] as $path) {
            $this->client->request('GET', $url.$path);
            self::assertResponseStatusCodeSame(403);
        }
        foreach (['/deactivate', '/reactivate'] as $path) {
            $this->post($url.$path);
            self::assertResponseStatusCodeSame(403);
        }

        $this->client->request('GET', $url.'/quota');
        $this->client->submitForm('Enregistrer le quota', ['chat_quota[quota]' => '0']);
        self::assertResponseRedirects($url, 303);
    }

    public function testAnUnknownAssociationIsNotFound(): void
    {
        $this->client->request('GET', '/admin/associations/019b5a00-0000-7000-8000-000000000000');

        self::assertResponseStatusCodeSame(404);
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

    private function findAssociation(string $slug): Association
    {
        $this->em->clear();

        return self::getContainer()->get(AssociationRepository::class)->getBySlug(new Slug($slug));
    }

    /**
     * @return list<list<string>>
     */
    private static function rows(Crawler $crawler): array
    {
        return $crawler->filter('main table tbody tr')->each(static fn (Crawler $row): array => $row->filter('td')->each(static fn (Crawler $cell): string => $cell->text()));
    }
}
