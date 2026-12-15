<?php
declare(strict_types=1);

namespace App\Tests\Functional\Infrastructure\Controller\Equipment;

use App\Domain\Model\Association;
use App\Domain\Model\AttributeType;
use App\Domain\Model\Category;
use App\Domain\Model\Equipment;
use App\Domain\Model\ProcessingMode;
use App\Domain\Repository\EquipmentRepository;
use App\Infrastructure\DataFixtures\Factory\AssociationFactory;
use App\Infrastructure\DataFixtures\Factory\CategoryFactory;
use App\Infrastructure\DataFixtures\Factory\EquipmentFactory;
use App\Infrastructure\DataFixtures\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The attribute fields of the equipment and unit forms, and the attributes on the equipment page (ADR 0027).
 */
final class EquipmentAttributesTest extends WebTestCase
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

    public function testTheEquipmentFormHasOneTypedFieldPerAttributeInTheOrderOfTheCategory(): void
    {
        $category = $this->allTypes(ProcessingMode::Individual);

        $crawler = $this->client->request('GET', $this->url('/materiel/new/'.$category->id));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('#equipment-attributes', 'Attributs');
        $fields = $crawler->filter('#equipment_attributeValues')->filter('input, select');
        self::assertSame(
            [['text', 'Marque (facultatif)'], ['text', 'Puissance (CV) (facultatif)'], ['date', 'Révision (facultatif)'], ['select', 'Homologué (facultatif)'], ['url', 'Notice (facultatif)']],
            $fields->each(fn (Crawler $field): array => ['select' === $field->nodeName() ? 'select' : (string) $field->attr('type'), $this->label($crawler, $field)]),
        );
        self::assertSame('decimal', $fields->eq(1)->attr('inputmode'));

        $this->client->submitForm('Enregistrer', [
            'equipment[name]' => 'Newmatic 360 25 CV',
            ...$this->fields($category, ['Marque' => ' Mercury ', 'Puissance (CV)' => '24,5', 'Révision' => '2026-03-15', 'Homologué' => '1', 'Notice' => 'https://example.org/notice.pdf']),
        ]);

        self::assertResponseRedirects();
        $equipment = $this->onlyEquipment();
        self::assertSame(
            ['Mercury', 24.5, '2026-03-15', true, 'https://example.org/notice.pdf'],
            array_map(static fn ($attribute): mixed => $equipment->attributeValues->get((string) $attribute->id), $category->attributes),
        );
    }

    public function testTheEquipmentFormRefusesAValueOfTheWrongType(): void
    {
        $category = $this->allTypes(ProcessingMode::Individual);
        $equipment = EquipmentFactory::createOne(['category' => $category, 'name' => 'Newmatic', 'attributeValues' => ['Marque' => 'Mercury', 'Puissance (CV)' => 25]]);

        $crawler = $this->client->request('GET', $this->url('/materiel/'.$equipment->id.'/edit'));
        self::assertSame('Mercury', $crawler->filter($this->selector($category, 'Marque'))->attr('value'));
        self::assertSame('25', $crawler->filter($this->selector($category, 'Puissance (CV)'))->attr('value'));

        $this->client->submitForm('Enregistrer', $this->fields($category, ['Puissance (CV)' => '25 CV', 'Notice' => 'ftp://example.org']));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Saisissez un nombre, par exemple 12 ou 12,5.');
        self::assertSelectorTextContains('body', 'Saisissez un lien qui commence par http:// ou https://.');
    }

    public function testEveryValueIsOptional(): void
    {
        $category = $this->allTypes(ProcessingMode::Individual);
        $equipment = EquipmentFactory::createOne(['category' => $category, 'name' => 'Newmatic', 'attributeValues' => ['Marque' => 'Mercury', 'Homologué' => false]]);

        $this->client->request('GET', $this->url('/materiel/'.$equipment->id.'/edit'));
        $this->client->submitForm('Enregistrer', $this->fields($category, ['Marque' => '', 'Homologué' => '']));

        self::assertResponseRedirects();
        self::assertTrue($this->onlyEquipment()->attributeValues->isEmpty());
    }

    public function testTheEquipmentPageShowsTheValuesWithTheFormatOfTheirType(): void
    {
        $category = $this->allTypes(ProcessingMode::Individual);
        $equipment = EquipmentFactory::createOne(['category' => $category, 'name' => 'Newmatic', 'attributeValues' => [
            'Marque' => 'Mercury',
            'Puissance (CV)' => 1234.5,
            'Révision' => '2026-03-15',
            'Homologué' => false,
            'Notice' => 'https://example.org/notice.pdf',
        ]]);

        $crawler = $this->client->request('GET', $this->url('/materiel/'.$equipment->id));

        self::assertResponseIsSuccessful();
        $section = $crawler->filter('section[aria-labelledby="attributes-title"]');
        self::assertSame(['Marque', 'Puissance (CV)', 'Révision', 'Homologué', 'Notice'], $section->filter('dt')->each(static fn (Crawler $dt): string => $dt->text()));
        self::assertSame(['Mercury', "1\u{202F}234,5", '15/03/2026', 'Non', 'https://example.org/notice.pdf (s’ouvre dans un nouvel onglet)'], $section->filter('dd')->each(static fn (Crawler $dd): string => $dd->text()));
        $link = $section->filter('a');
        self::assertSame(['https://example.org/notice.pdf', '_blank', 'noopener noreferrer'], [$link->attr('href'), $link->attr('target'), $link->attr('rel')]);
    }

    public function testTheEquipmentPageLeavesOutTheEmptyAttributes(): void
    {
        $category = $this->allTypes(ProcessingMode::Individual);
        $equipment = EquipmentFactory::createOne(['category' => $category, 'name' => 'Newmatic', 'attributeValues' => ['Notice' => 'https://example.org']]);

        $crawler = $this->client->request('GET', $this->url('/materiel/'.$equipment->id));

        self::assertSame(['Notice'], $crawler->filter('section[aria-labelledby="attributes-title"] dt')->each(static fn (Crawler $dt): string => $dt->text()));

        $empty = EquipmentFactory::createOne(['category' => $category, 'name' => 'Le semi']);
        $crawler = $this->client->request('GET', $this->url('/materiel/'.$empty->id));
        self::assertCount(0, $crawler->filter('section[aria-labelledby="attributes-title"]'));
    }

    public function testAUnitReplacesTheValuesOfItsEquipment(): void
    {
        $category = CategoryFactory::createOne([
            'association' => $this->association,
            'name' => 'Dériveurs',
            'processingMode' => ProcessingMode::Pooled,
            'attributes' => ['Taille de voile' => AttributeType::Text],
        ]);
        $lasers = EquipmentFactory::createOne([
            'category' => $category,
            'name' => 'Lasers XD régate',
            'unitLabels' => ['207665'],
            'attributeValues' => ['Taille de voile' => 'Radial'],
        ]);
        $field = 'equipment_unit[attributeValues]['.$category->attributes[0]->id.']';

        $crawler = $this->client->request('GET', $this->url('/materiel/'.$lasers->id));
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('section[aria-labelledby="add-unit-title"]', 'Valeur du matériel : Radial.');
        self::assertSame(['Ceux du matériel'], $crawler->filter('td[data-label="Attributs propres"]')->each(static fn (Crawler $cell): string => $cell->text()));

        $this->client->submitForm('Ajouter l’unité', ['equipment_unit[label]' => '207653', $field => 'Standard']);
        self::assertResponseRedirects();

        $crawler = $this->client->request('GET', $this->url('/materiel/'.$lasers->id));
        self::assertSame(['Taille de voile Standard', 'Ceux du matériel'], $crawler->filter('td[data-label="Attributs propres"]')->each(static fn (Crawler $cell): string => $cell->text()));

        $unit = $this->onlyEquipment()->unitByLabel('207653');
        $crawler = $this->client->request('GET', $this->url('/materiel/'.$lasers->id.'/units/'.$unit->id.'/modifier'));
        self::assertSame('Standard', $crawler->filter('input[name="equipment_unit_edit[attributeValues]['.$category->attributes[0]->id.']"]')->attr('value'));
        $this->client->submitForm('Enregistrer', ['equipment_unit_edit[attributeValues]['.$category->attributes[0]->id.']' => '']);

        self::assertResponseRedirects();
        $unit = $this->onlyEquipment()->unitByLabel('207653');
        self::assertTrue($unit->attributeValues->isEmpty());
        self::assertSame('Radial', $unit->effectiveAttributeValue((string) $category->attributes[0]->id));
    }

    public function testTheValuesOfAnotherAssociationAreNotReachable(): void
    {
        $other = CategoryFactory::createOne([
            'association' => AssociationFactory::createOne(),
            'processingMode' => ProcessingMode::Individual,
            'attributes' => ['Marque' => AttributeType::Text],
        ]);
        $equipment = EquipmentFactory::createOne(['category' => $other, 'attributeValues' => ['Marque' => 'Mercury']]);

        $this->client->request('GET', $this->url('/materiel/'.$equipment->id));
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', $this->url('/materiel/'.$equipment->id.'/edit'));
        self::assertResponseStatusCodeSame(404);
    }

    private function allTypes(ProcessingMode $processingMode): Category
    {
        return CategoryFactory::createOne([
            'association' => $this->association,
            'name' => 'Bateaux moteur',
            'processingMode' => $processingMode,
            'attributes' => [
                'Marque' => AttributeType::Text,
                'Puissance (CV)' => AttributeType::Number,
                'Révision' => AttributeType::Date,
                'Homologué' => AttributeType::YesNo,
                'Notice' => AttributeType::Url,
            ],
        ]);
    }

    /**
     * @param array<string, string> $values by attribute name
     *
     * @return array<string, string> by field name
     */
    private function fields(Category $category, array $values): array
    {
        $fields = [];
        foreach ($values as $name => $value) {
            $fields['equipment[attributeValues]['.$category->attributeByName($name)->id.']'] = $value;
        }

        return $fields;
    }

    private function selector(Category $category, string $name): string
    {
        return '[name="equipment[attributeValues]['.$category->attributeByName($name)->id.']"]';
    }

    private function label(Crawler $crawler, Crawler $field): string
    {
        return $crawler->filter('label[for="'.$field->attr('id').'"]')->text();
    }

    private function onlyEquipment(): Equipment
    {
        $this->em->clear();
        $equipment = self::getContainer()->get(EquipmentRepository::class)->listByAssociation($this->association->id);
        self::assertCount(1, $equipment);

        return $equipment[0];
    }

    private function url(string $path): string
    {
        return '/'.$this->association->slug->value.$path;
    }
}
