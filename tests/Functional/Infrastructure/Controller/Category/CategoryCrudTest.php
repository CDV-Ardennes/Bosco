<?php
declare(strict_types=1);

namespace App\Tests\Functional\Infrastructure\Controller\Category;

use App\Domain\Model\Association;
use App\Domain\Model\Category;
use App\Domain\Model\ProcessingMode;
use App\Domain\Model\User;
use App\Domain\Repository\CategoryRepository;
use App\Infrastructure\DataFixtures\Factory\AssociationFactory;
use App\Infrastructure\DataFixtures\Factory\CategoryFactory;
use App\Infrastructure\DataFixtures\Factory\EquipmentFactory;
use App\Infrastructure\DataFixtures\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class CategoryCrudTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private Association $association;
    private User $user;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        // One kernel for the whole test, so that the requests run in the transaction of the test.
        $this->client->disableReboot();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();
        $this->association = AssociationFactory::createOne(['name' => 'Club de voile']);
        $this->user = UserFactory::createOne(['association' => $this->association]);
        $this->client->loginUser($this->user);
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testItListsTheCategoriesOfTheAssociationOnly(): void
    {
        $this->category('Voiles', ProcessingMode::Pooled);
        $this->category('Bateaux', ProcessingMode::Individual);
        $this->category('Plots', ProcessingMode::Quantity);
        CategoryFactory::createOne(['association' => AssociationFactory::createOne(), 'name' => 'Balles']);

        $crawler = $this->client->request('GET', $this->url('/categories'));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h1', 'Catégories de matériel');
        self::assertSame(
            [['Bateaux', 'Pièce unique'], ['Plots', 'Quantité'], ['Voiles', 'Unités identifiées']],
            $crawler->filter('tbody tr')->each(static fn ($row): array => $row->filter('td')->each(static fn ($cell): string => $cell->text())),
        );
    }

    public function testItSaysWhenTheAssociationHasNoCategory(): void
    {
        $this->client->request('GET', $this->url('/categories'));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Aucune catégorie pour le moment.');
    }

    public function testAnUnknownAssociationIsNotFound(): void
    {
        $this->client->request('GET', '/unknown-club/categories');

        self::assertResponseStatusCodeSame(404);
    }

    public function testItCreatesACategory(): void
    {
        $this->client->request('GET', $this->url('/categories/new'));
        $this->client->submitForm('Enregistrer', [
            'category[name]' => ' Bateaux ',
            'category[processingMode]' => 'individual',
            'category[description]' => 'Dériveurs',
        ]);

        self::assertResponseRedirects();
        $this->client->followRedirect();
        self::assertSelectorTextSame('h1', 'Bateaux');
        self::assertSelectorTextContains('.flash-success', 'La catégorie a été créée.');
        self::assertSelectorTextContains('dl', 'Pièce unique');
        self::assertSelectorTextContains('dl', 'Dériveurs');

        $categories = $this->categories()->listByAssociation($this->association->id);
        self::assertCount(1, $categories);
        self::assertSame('Bateaux', $categories[0]->name);
        self::assertSame(ProcessingMode::Individual, $categories[0]->processingMode);
    }

    public function testItOffersTheThreeProcessingModesInFrench(): void
    {
        $crawler = $this->client->request('GET', $this->url('/categories/new'));

        self::assertSame(
            ['Quantité', 'Unités identifiées', 'Pièce unique'],
            $crawler->filter('#category_processingMode .choice__label')->each(static fn ($label): string => $label->text()),
        );
        self::assertSame(
            'Des pièces identifiées une à une, comme les gilets M1, M2 ou XL1.',
            $crawler->filter('#category_processingMode_1_help')->text(),
        );
        self::assertSame('category_processingMode_1_help', $crawler->filter('#category_processingMode_1')->attr('aria-describedby'));
    }

    public function testItMarksTheOptionalFields(): void
    {
        $this->client->request('GET', $this->url('/categories/new'));

        self::assertSelectorTextSame('label[for=category_name]', 'Nom');
        self::assertSelectorTextSame('label[for=category_description]', 'Description (facultatif)');
    }

    public function testItRejectsAnEmptyNameAndAMissingProcessingMode(): void
    {
        $this->client->request('GET', $this->url('/categories/new'));
        $this->client->submitForm('Enregistrer', ['category[name]' => '  ']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Cette valeur ne doit pas être vide.');
        self::assertSelectorTextContains('body', 'Choisissez un mode de traitement des matériels.');
        self::assertSame([], $this->categories()->listByAssociation($this->association->id));
    }

    public function testItSummarizesTheErrorsWhenTwoFieldsAreWrong(): void
    {
        $this->client->request('GET', $this->url('/categories/new'));
        $crawler = $this->client->submitForm('Enregistrer', ['category[name]' => '  ']);

        self::assertSelectorTextSame('.form-summary h2', 'Corrigez les 2 erreurs ci-dessous.');
        self::assertSame(
            [['Nom', '#category_name'], ['Mode de traitement des matériels', '#category_processingMode']],
            $crawler->filter('.form-summary a')->each(static fn ($link): array => [$link->text(), $link->attr('href')]),
        );
        self::assertSelectorTextSame('.field--invalid #category_name_error1', 'Cette valeur ne doit pas être vide.');
    }

    public function testItRejectsTheNameOfAnotherCategoryOfTheAssociationWithoutRegardToCase(): void
    {
        $this->category('Bateaux');

        $this->client->request('GET', $this->url('/categories/new'));
        $this->client->submitForm('Enregistrer', [
            'category[name]' => 'BATEAUX',
            'category[processingMode]' => 'quantity',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Une catégorie de l’association porte déjà ce nom.');
        self::assertSelectorNotExists('.form-summary', 'One wrong field has its error under the field only.');
        self::assertCount(1, $this->categories()->listByAssociation($this->association->id));
    }

    public function testItAcceptsTheNameOfACategoryOfAnotherAssociation(): void
    {
        CategoryFactory::createOne(['association' => AssociationFactory::createOne(), 'name' => 'Bateaux']);

        $this->client->request('GET', $this->url('/categories/new'));
        $this->client->submitForm('Enregistrer', [
            'category[name]' => 'Bateaux',
            'category[processingMode]' => 'individual',
        ]);

        self::assertResponseRedirects();
        self::assertCount(1, $this->categories()->listByAssociation($this->association->id));
    }

    public function testItShowsACategory(): void
    {
        $category = $this->category('Gilets', ProcessingMode::Pooled, 'Gilets numérotés');

        $this->client->request('GET', $this->url('/categories/'.$category->id));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h1', 'Gilets');
        self::assertSelectorTextContains('dl', 'Unités identifiées');
        self::assertSelectorTextContains('dl', 'Gilets numérotés');
    }

    public function testItUpdatesACategory(): void
    {
        $category = $this->category('Gilets', ProcessingMode::Quantity, 'Gilets de sauvetage');

        $this->client->request('GET', $this->url('/categories/'.$category->id.'/edit'));
        $this->client->submitForm('Enregistrer', [
            'category[name]' => 'Gilets de sauvetage',
            'category[processingMode]' => 'pooled',
            'category[description]' => '',
        ]);

        self::assertResponseRedirects($this->url('/categories/'.$category->id));
        $this->em->clear();
        $updated = $this->categories()->get($this->association->id, $category->id);
        self::assertSame('Gilets de sauvetage', $updated->name);
        self::assertSame(ProcessingMode::Pooled, $updated->processingMode);
        self::assertNull($updated->description);
    }

    public function testTheProcessingModeOfACategoryThatHasEquipmentCannotChange(): void
    {
        $category = $this->category('Gilets', ProcessingMode::Quantity);
        EquipmentFactory::createOne(['category' => $category]);

        $crawler = $this->client->request('GET', $this->url('/categories/'.$category->id.'/edit'));
        self::assertCount(3, $crawler->filter('#category_processingMode input[disabled]'));
        self::assertSelectorTextContains('body', 'Le mode ne peut plus changer : la catégorie contient du matériel.');

        $form = $crawler->selectButton('Enregistrer')->form();
        // A browser doesn't send a disabled field. This request sends it anyway, as a forged request would.
        $this->client->request('POST', $form->getUri(), array_replace_recursive($form->getPhpValues(), [
            'category' => ['name' => 'Gilets de sauvetage', 'processingMode' => 'pooled'],
        ]));

        self::assertResponseRedirects();
        $this->em->clear();
        $updated = $this->categories()->get($this->association->id, $category->id);
        self::assertSame('Gilets de sauvetage', $updated->name);
        self::assertSame(ProcessingMode::Quantity, $updated->processingMode);
    }

    public function testDeletingACategoryDeletesItsEquipment(): void
    {
        $category = $this->category('Gilets');
        EquipmentFactory::createOne(['category' => $category]);

        $this->client->request('GET', $this->url('/categories/'.$category->id));
        self::assertSelectorTextContains('.danger-zone', 'elle supprime aussi le matériel de la catégorie');
        $this->client->submitForm('Supprimer');

        self::assertResponseRedirects($this->url('/categories'));
        self::assertSame(0, $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM equipment'));
    }

    public function testItKeepsTheNameOfTheEditedCategory(): void
    {
        $category = $this->category('Gilets');

        $this->client->request('GET', $this->url('/categories/'.$category->id.'/edit'));
        $this->client->submitForm('Enregistrer', ['category[name]' => 'GILETS']);

        self::assertResponseRedirects();
    }

    public function testItDeletesACategory(): void
    {
        $category = $this->category('Gilets');
        $kept = $this->category('Bateaux');

        $this->client->request('GET', $this->url('/categories/'.$category->id));
        $this->client->submitForm('Supprimer');

        self::assertResponseRedirects($this->url('/categories'));
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-success', 'La catégorie a été supprimée.');
        self::assertSame([$kept->name], array_map(
            static fn (Category $category): string => $category->name,
            $this->categories()->listByAssociation($this->association->id),
        ));
    }

    public function testItRefusesToDeleteWithoutAValidCsrfToken(): void
    {
        $category = $this->category('Gilets');

        $this->client->request('POST', $this->url('/categories/'.$category->id.'/delete'), ['_token' => 'csrf-token']);

        self::assertResponseStatusCodeSame(403);
        self::assertCount(1, $this->categories()->listByAssociation($this->association->id));
    }

    public function testACategoryOfAnotherAssociationIsNotFound(): void
    {
        $other = CategoryFactory::createOne(['association' => AssociationFactory::createOne(), 'name' => 'Balles']);
        $path = $this->url('/categories/'.$other->id);

        $this->client->request('GET', $path);
        self::assertResponseStatusCodeSame(404);

        $this->client->request('GET', $path.'/edit');
        self::assertResponseStatusCodeSame(404);

        $this->client->request('GET', $this->url('/categories'));
        $this->client->request('POST', $path.'/delete', ['_token' => 'csrf-token']);
        self::assertResponseStatusCodeSame(404);
        self::assertCount(1, $this->categories()->listByAssociation($other->association->id));
    }

    public function testTheCreationAndTheDeletionAreLoggedWithTheUser(): void
    {
        $this->client->request('GET', $this->url('/categories/new'));
        $this->client->submitForm('Enregistrer', ['category[name]' => 'Gilets', 'category[processingMode]' => 'pooled']);
        $category = $this->categories()->listByAssociation($this->association->id)[0];
        $this->client->request('GET', $this->url('/categories/'.$category->id));
        $this->client->submitForm('Supprimer');

        self::assertSame(
            [
                ['action' => 'category.created', 'target_id' => (string) $category->id, 'changes' => '{"name": "Gilets", "attributes": [], "description": null, "association_id": "'.$this->association->id.'", "processing_mode": "pooled"}'],
                ['action' => 'category.deleted', 'target_id' => (string) $category->id, 'changes' => '{"label": "Gilets"}'],
            ],
            $this->entriesOfTheUser(),
        );
    }

    private function category(string $name, ProcessingMode $processingMode = ProcessingMode::Quantity, ?string $description = null): Category
    {
        return CategoryFactory::createOne([
            'association' => $this->association,
            'name' => $name,
            'processingMode' => $processingMode,
            'description' => $description,
        ]);
    }

    private function categories(): CategoryRepository
    {
        return self::getContainer()->get(CategoryRepository::class);
    }

    private function url(string $path): string
    {
        return '/'.$this->association->slug->value.$path;
    }

    /**
     * @return list<array<string, mixed>> the action, target id and changes of the entries of the logged-in user
     */
    private function entriesOfTheUser(): array
    {
        return $this->em->getConnection()->fetchAllAssociative(
            'SELECT action, target_id, changes FROM audit_log WHERE actor_id = :actor ORDER BY id',
            ['actor' => (string) $this->user->id],
        );
    }
}
