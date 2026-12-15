<?php
declare(strict_types=1);

namespace App\Tests\Functional\Infrastructure\Controller\Category;

use App\Domain\Model\Association;
use App\Domain\Model\AttributeType;
use App\Domain\Model\Category;
use App\Domain\Model\Equipment;
use App\Domain\Model\ProcessingMode;
use App\Domain\Repository\CategoryRepository;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\ValueObject\AttributeDefinition;
use App\Infrastructure\DataFixtures\Factory\AssociationFactory;
use App\Infrastructure\DataFixtures\Factory\CategoryFactory;
use App\Infrastructure\DataFixtures\Factory\EquipmentFactory;
use App\Infrastructure\DataFixtures\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The attributes of the category form (ADR 0027). The requests post the rows as the form_collection Stimulus controller
 * leaves them: a new row has the next index, and the move buttons change the positions.
 */
final class CategoryAttributesTest extends WebTestCase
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
        $this->client->loginUser(UserFactory::createOne(['association' => $this->association]));
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testItCreatesACategoryWithItsAttributes(): void
    {
        $crawler = $this->client->request('GET', $this->url('/categories/new'));
        self::assertCount(1, $crawler->filter('fieldset[data-controller="form-collection"] [data-form-collection-target="add"]'));
        $values = $this->values($crawler);
        $values['category']['name'] = 'Bateaux moteur';
        $values['category']['processingMode'] = 'individual';
        $values['category']['attributes'] = [
            ['id' => '', 'name' => 'Marque', 'type' => 'text', 'position' => '0'],
            ['id' => '', 'name' => 'Puissance (CV)', 'type' => 'number', 'position' => '1'],
        ];
        $this->client->request('POST', $this->url('/categories/new'), $values);

        self::assertResponseStatusCodeSame(303);
        $category = $this->categories()->listByAssociation($this->association->id)[0];
        self::assertSame([['Marque', AttributeType::Text], ['Puissance (CV)', AttributeType::Number]], self::definitions($category));

        $crawler = $this->client->request('GET', $this->url('/categories/'.$category->id.'/edit'));
        self::assertSame(['Marque', 'Puissance (CV)'], $crawler->filter('input[name$="[name]"][name^="category[attributes]"]')->each(static fn (Crawler $input): string => (string) $input->attr('value')));
    }

    public function testItRefusesTwoAttributesWithTheSameName(): void
    {
        $values = $this->values($this->client->request('GET', $this->url('/categories/new')));
        $values['category']['name'] = 'Bateaux moteur';
        $values['category']['processingMode'] = 'individual';
        $values['category']['attributes'] = [
            ['id' => '', 'name' => 'Marque', 'type' => 'text', 'position' => '0'],
            ['id' => '', 'name' => ' marque ', 'type' => 'number', 'position' => '1'],
        ];
        $this->client->request('POST', $this->url('/categories/new'), $values);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.field--invalid', 'La catégorie a déjà un attribut avec ce nom.');
        self::assertSame([], $this->categories()->listByAssociation($this->association->id));
    }

    public function testRenamingAndReorderingKeepTheValues(): void
    {
        [$category, $equipment] = $this->motorBoats();

        $values = $this->editValues($category);
        // "Puissance" moves up: the controller swaps the positions.
        $values['category']['attributes'][0]['name'] = 'Marque du moteur';
        $values['category']['attributes'][0]['position'] = '1';
        $values['category']['attributes'][1]['position'] = '0';
        $this->client->request('POST', $this->url('/categories/'.$category->id.'/edit'), $values);

        self::assertResponseStatusCodeSame(303);
        [$category, $equipment] = $this->reload($category, $equipment);
        self::assertSame([['Puissance', AttributeType::Number], ['Marque du moteur', AttributeType::Text]], self::definitions($category));
        self::assertSame(['Mercury', 25], [$equipment->attributeValues->get((string) $category->attributes[1]->id), $equipment->attributeValues->get((string) $category->attributes[0]->id)]);
    }

    public function testRemovingAnAttributeAsksToConfirmTheValuesItDrops(): void
    {
        [$category, $equipment] = $this->motorBoats();

        $values = $this->editValues($category);
        unset($values['category']['attributes'][0]);
        $crawler = $this->client->request('POST', $this->url('/categories/'.$category->id.'/edit'), $values);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#attributes-dropped', 'Cette modification supprime 1 valeur du matériel de la catégorie.');
        [$category, $equipment] = $this->reload($category, $equipment);
        self::assertCount(2, $category->attributes, 'Nothing changes before the confirmation.');

        $this->client->submit($crawler->selectButton('Confirmer et enregistrer')->form());

        self::assertResponseStatusCodeSame(303);
        [$category, $equipment] = $this->reload($category, $equipment);
        self::assertSame([['Puissance', AttributeType::Number]], self::definitions($category));
        self::assertSame([(string) $category->attributes[0]->id => 25], $equipment->attributeValues->toArray());
    }

    public function testChangingATypeConvertsTheValuesAndCountsTheDroppedOnes(): void
    {
        [$category, $equipment] = $this->motorBoats();
        $other = EquipmentFactory::createOne(['category' => $category, 'name' => 'Le semi', 'attributeValues' => ['Marque' => '25']]);

        $values = $this->editValues($category);
        $values['category']['attributes'][0]['type'] = 'number';
        $crawler = $this->client->request('POST', $this->url('/categories/'.$category->id.'/edit'), $values);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#attributes-dropped', 'Cette modification supprime 1 valeur');
        $this->client->submit($crawler->selectButton('Confirmer et enregistrer')->form());

        self::assertResponseStatusCodeSame(303);
        [$category, $equipment] = $this->reload($category, $equipment);
        $brand = (string) $category->attributes[0]->id;
        self::assertSame(AttributeType::Number, $category->attributes[0]->type);
        self::assertNull($equipment->attributeValues->get($brand), '"Mercury" is not a number.');
        $this->em->clear();
        self::assertSame(25, self::getContainer()->get(EquipmentRepository::class)->get($this->association->id, $other->id)->attributeValues->get($brand));
    }

    public function testAChangeThatDropsNoValueNeedsNoConfirmation(): void
    {
        [$category, $equipment] = $this->motorBoats();

        $values = $this->editValues($category);
        $values['category']['attributes'][1]['type'] = 'text';
        $this->client->request('POST', $this->url('/categories/'.$category->id.'/edit'), $values);

        self::assertResponseStatusCodeSame(303);
        [$category, $equipment] = $this->reload($category, $equipment);
        self::assertSame('25', $equipment->attributeValues->get((string) $category->attributes[1]->id));
    }

    /**
     * A category with "Marque" (text) and "Puissance" (number), and a boat with both values.
     *
     * @return array{Category, Equipment}
     */
    private function motorBoats(): array
    {
        $category = CategoryFactory::createOne([
            'association' => $this->association,
            'name' => 'Bateaux moteur',
            'processingMode' => ProcessingMode::Individual,
            'attributes' => ['Marque' => AttributeType::Text, 'Puissance' => AttributeType::Number],
        ]);
        $equipment = EquipmentFactory::createOne(['category' => $category, 'name' => 'Newmatic', 'attributeValues' => ['Marque' => 'Mercury', 'Puissance' => 25]]);

        return [$category, $equipment];
    }

    /**
     * @return array{Category, Equipment}
     */
    private function reload(Category $category, Equipment $equipment): array
    {
        $this->em->clear();

        return [
            $this->categories()->get($this->association->id, $category->id),
            self::getContainer()->get(EquipmentRepository::class)->get($this->association->id, $equipment->id),
        ];
    }

    /**
     * @return array{category: array<string, mixed>&array{attributes: array<int, array<string, string>>}}
     */
    private function editValues(Category $category): array
    {
        return $this->values($this->client->request('GET', $this->url('/categories/'.$category->id.'/edit')));
    }

    /**
     * @return array{category: array<string, mixed>&array{attributes: array<int, array<string, string>>}}
     */
    private function values(Crawler $crawler): array
    {
        /** @var array{category: array<string, mixed>} $values */
        $values = $crawler->selectButton('Enregistrer')->form()->getPhpValues();
        $values['category']['attributes'] ??= [];
        /** @var array{category: array<string, mixed>&array{attributes: array<int, array<string, string>>}} $typed */
        $typed = $values;

        return $typed;
    }

    /**
     * @return list<array{string, AttributeType}>
     */
    private static function definitions(Category $category): array
    {
        return array_map(static fn (AttributeDefinition $attribute): array => [$attribute->name, $attribute->type], $category->attributes);
    }

    private function categories(): CategoryRepository
    {
        return self::getContainer()->get(CategoryRepository::class);
    }

    private function url(string $path): string
    {
        return '/'.$this->association->slug->value.$path;
    }
}
