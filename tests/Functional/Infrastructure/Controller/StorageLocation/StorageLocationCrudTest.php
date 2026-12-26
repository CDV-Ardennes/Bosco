<?php
declare(strict_types=1);

namespace App\Tests\Functional\Infrastructure\Controller\StorageLocation;

use App\Domain\Model\Association;
use App\Domain\Model\Category;
use App\Domain\Model\Equipment;
use App\Domain\Model\ProcessingMode;
use App\Domain\Model\StorageLocation;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\Repository\StorageLocationRepository;
use App\Infrastructure\DataFixtures\Factory\AssociationFactory;
use App\Infrastructure\DataFixtures\Factory\CategoryFactory;
use App\Infrastructure\DataFixtures\Factory\EquipmentFactory;
use App\Infrastructure\DataFixtures\Factory\StorageLocationFactory;
use App\Infrastructure\DataFixtures\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The pages of the storage locations, and the places of the equipment and of the units in the equipment pages (ADR 0012).
 */
final class StorageLocationCrudTest extends WebTestCase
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

    public function testAnAdminCreatesRenamesAndDeletesALocation(): void
    {
        $this->logInAdmin();

        $this->client->request('GET', $this->url('/emplacements'));
        self::assertSelectorTextSame('.empty', 'Aucun emplacement pour le moment.');
        $this->client->clickLink('Nouvel emplacement');
        $this->client->submitForm('Enregistrer', ['storage_location[name]' => ' Hangar ']);
        self::assertResponseRedirects($this->url('/emplacements'));
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-success', 'L’emplacement a été créé.');
        self::assertSame(['Hangar'], $this->names());

        $this->client->clickLink('Hangar');
        self::assertSelectorTextSame('h1', 'Hangar');
        $this->client->clickLink('Renommer');
        $this->client->submitForm('Enregistrer', ['storage_location[name]' => 'HANGAR']);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-success', 'L’emplacement a été renommé.');
        self::assertSame(['HANGAR'], $this->names(), 'The name of the location itself is not a duplicate.');

        $this->client->submitForm('Supprimer');
        self::assertResponseRedirects($this->url('/emplacements'));
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-success', 'L’emplacement a été supprimé.');
        self::assertSame([], $this->names());
    }

    public function testANameIsRequiredAndUniqueInTheAssociation(): void
    {
        $this->logInAdmin();
        $this->location('Hangar');
        $trailer = $this->location('Remorque');
        StorageLocationFactory::createOne(['name' => 'Voilerie']);

        foreach (['/emplacements/new', '/emplacements/'.$trailer->id.'/edit'] as $path) {
            $this->client->request('GET', $this->url($path));
            $this->client->submitForm('Enregistrer', ['storage_location[name]' => ' hANGAR ']);
            self::assertResponseStatusCodeSame(422);
            self::assertSelectorTextContains('.field--invalid', 'Un emplacement de l’association porte déjà ce nom.');

            $this->client->submitForm('Enregistrer', ['storage_location[name]' => ' ']);
            self::assertResponseStatusCodeSame(422);
            self::assertSelectorTextContains('.field--invalid', 'Cette valeur ne doit pas être vide.');
        }

        $this->client->request('GET', $this->url('/emplacements/new'));
        $this->client->submitForm('Enregistrer', ['storage_location[name]' => 'Voilerie']);
        self::assertResponseRedirects(message: 'Another association can have the same name.');
        self::assertSame(['Hangar', 'Remorque', 'Voilerie'], $this->names());
    }

    public function testALocationInUseIsNotDeleted(): void
    {
        $this->logInAdmin();
        $shed = $this->location('Hangar');
        $this->equipment(ProcessingMode::Pooled, 'Gilets', ['storageLocation' => $shed, 'unitLabels' => ['M1', 'M2'], 'unitLocations' => ['M1' => $shed]]);

        $crawler = $this->client->request('GET', $this->url('/emplacements'));
        self::assertCount(0, $crawler->filter('main form'), 'The list has no delete button for a location in use.');

        $this->client->request('GET', $this->url('/emplacements/'.$shed->id));
        self::assertSelectorTextContains('.danger-zone', '2 matériels ou unités utilisent cet emplacement');
        self::assertSelectorNotExists('.danger-zone button');

        $this->client->request('POST', $this->url('/emplacements/'.$shed->id.'/delete'), ['_token' => 'csrf-token'], server: ['HTTP_ORIGIN' => 'http://localhost']);
        self::assertResponseRedirects($this->url('/emplacements/'.$shed->id));
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-error', 'L’emplacement n’a pas été supprimé, car il est utilisé.');
        self::assertSelectorTextContains('.danger-zone', '2 matériels ou unités');
        self::assertSame(['Hangar'], $this->names());
    }

    public function testAMemberReadsTheLocationsButDoesNotManageThem(): void
    {
        $this->logInMember();
        $shed = $this->location('Hangar');

        $this->client->request('GET', $this->url('/emplacements'));
        self::assertResponseIsSuccessful();
        self::assertSelectorTextNotContains('main', 'Nouvel emplacement');
        self::assertSelectorTextNotContains('main', 'Renommer');
        self::assertSelectorNotExists('main form');
        $this->client->request('GET', $this->url('/emplacements/'.$shed->id));
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('.danger-zone');
        self::assertSelectorTextNotContains('main', 'Renommer');

        foreach ([['GET', '/emplacements/new'], ['POST', '/emplacements/new'], ['GET', '/emplacements/'.$shed->id.'/edit'], ['POST', '/emplacements/'.$shed->id.'/edit'], ['POST', '/emplacements/'.$shed->id.'/delete']] as [$method, $path]) {
            $this->client->request($method, $this->url($path), ['_token' => 'csrf-token'], server: ['HTTP_ORIGIN' => 'http://localhost']);
            self::assertResponseStatusCodeSame(403, $method.' '.$path);
        }
        self::assertSame(['Hangar'], $this->names());
    }

    public function testALocationOfAnotherAssociationIsNotFound(): void
    {
        $this->logInAdmin();
        $other = StorageLocationFactory::createOne(['name' => 'Local']);

        foreach ([['GET', ''], ['GET', '/edit'], ['POST', '/delete']] as [$method, $action]) {
            $this->client->request($method, $this->url('/emplacements/'.$other->id.$action), ['_token' => 'csrf-token'], server: ['HTTP_ORIGIN' => 'http://localhost']);
            self::assertResponseStatusCodeSame(404, $method.' '.$action);
        }
    }

    public function testThePageOfALocationListsTheEquipmentAndTheUnitsStoredThere(): void
    {
        $this->logInMember();
        $shed = $this->location('Hangar');
        $trailer = $this->location('Remorque');
        $this->equipment(ProcessingMode::Quantity, 'Bouées', ['storageLocation' => $shed, 'locationDetail' => 'Rack 03', 'quantity' => 6]);
        $this->equipment(ProcessingMode::Quantity, 'Ancres', ['storageLocation' => $shed, 'quantity' => 2]);
        $this->equipment(ProcessingMode::Pooled, 'Gilets', ['storageLocation' => $shed, 'locationDetail' => 'Rack 01', 'unitLabels' => ['M1', 'M2', 'M3'], 'unitLocations' => ['M2' => $trailer], 'unitLocationDetails' => ['M3' => 'Rack 02']]);
        $this->equipment(ProcessingMode::Pooled, 'Lasers', ['storageLocation' => $shed, 'unitLabels' => ['1'], 'unitLocations' => ['1' => $trailer]]);
        $this->equipment(ProcessingMode::Quantity, 'Verres');

        $crawler = $this->client->request('GET', $this->url('/emplacements'));
        self::assertSame([['Hangar', '4'], ['Remorque', '2']], self::rows($crawler));

        $this->client->clickLink('Hangar');
        self::assertSame(
            [
                ['Ancres', 'Sans précision'],
                ['Bouées', 'Rack 03'],
                ['Gilets', 'M1 En service Rack 01 M3 En service Rack 02'],
                ['Lasers', 'Aucune unité ici'],
            ],
            self::namesAndPlaces($this->client->getCrawler()),
        );

        $crawler = $this->client->request('GET', $this->url('/emplacements/'.$trailer->id));
        self::assertSame([['Gilets', 'M2 En service'], ['Lasers', '1 En service']], self::namesAndPlaces($crawler));
    }

    public function testTheEquipmentListHasALocationColumnAndAFilterThatThePagesKeep(): void
    {
        $this->logInMember();
        $shed = $this->location('Hangar');
        $trailer = $this->location('Remorque');
        $empty = $this->location('Voilerie');
        $plots = $this->category(ProcessingMode::Quantity);
        foreach (range(1, 26) as $number) {
            EquipmentFactory::createOne(['category' => $plots, 'name' => \sprintf('Plot %02d', $number), 'storageLocation' => $shed]);
        }
        EquipmentFactory::createOne(['category' => $plots, 'name' => 'Verres']);
        $this->equipment(ProcessingMode::Pooled, 'Gilets', ['storageLocation' => $shed, 'unitLabels' => ['M1', 'M2'], 'unitLocations' => ['M2' => $trailer]]);
        $this->equipment(ProcessingMode::Pooled, 'Lasers', ['storageLocation' => $shed, 'unitLabels' => ['1'], 'unitLocations' => ['1' => $trailer]]);

        $this->client->request('GET', $this->url('/materiel'));
        $crawler = $this->client->submitForm('Filtrer', ['emplacement' => (string) $trailer->id], 'GET');
        self::assertSame([['Gilets', 'Plusieurs emplacements'], ['Lasers', 'Remorque']], self::namesAndPlaces($crawler));
        self::assertSame('Remorque', $crawler->filter('#equipment-location option[selected]')->text());

        $crawler = $this->client->submitForm('Filtrer', ['emplacement' => (string) $shed->id], 'GET');
        self::assertCount(25, $crawler->filter('tbody tr'));
        $crawler = $this->client->click($crawler->filter('nav.pager a[rel="next"]')->link());
        self::assertSame([['Plot 24', 'Hangar'], ['Plot 25', 'Hangar'], ['Plot 26', 'Hangar']], self::namesAndPlaces($crawler));
        self::assertSame('Hangar', $crawler->filter('#equipment-location option[selected]')->text());

        $this->client->submitForm('Filtrer', ['emplacement' => (string) $empty->id], 'GET');
        self::assertSelectorTextSame('.empty', 'Aucun matériel dans cet emplacement.');
        $crawler = $this->client->submitForm('Filtrer', ['emplacement' => ''], 'GET');
        self::assertSelectorExists('nav.pager');
        self::assertSame('Gilets', $crawler->filter('tbody td')->first()->text());

        $crawler = $this->client->request('GET', $this->url('/materiel/categorie/'.$plots->id.'?emplacement='.$shed->id));
        self::assertSelectorTextSame('nav.pager a[rel="next"]', 'Suivant');
        self::assertSame($this->url('/materiel/categorie/'.$plots->id), $crawler->filter('form.filters')->attr('action'));
    }

    public function testTheFilterRefusesAnUnknownLocation(): void
    {
        $this->logInMember();
        $other = StorageLocationFactory::createOne();

        foreach ([(string) $other->id, 'hangar'] as $value) {
            $this->client->request('GET', $this->url('/materiel?emplacement='.$value));
            self::assertResponseStatusCodeSame(404, $value);
        }
    }

    public function testAMemberStoresAnEquipmentAndAUnit(): void
    {
        $this->logInMember();
        $shed = $this->location('Hangar');
        $trailer = $this->location('Remorque');
        $equipment = $this->equipment(ProcessingMode::Pooled, 'Gilets', ['unitLabels' => ['M1']]);
        $unit = $equipment->units()[0];

        $this->client->request('GET', $this->url('/materiel/'.$equipment->id));
        self::assertSelectorTextNotContains('table.units thead', 'Emplacement');

        $crawler = $this->client->request('GET', $this->url('/materiel/'.$equipment->id.'/edit'));
        self::assertSame(['Aucun emplacement', 'Hangar', 'Remorque'], $crawler->filter('#equipment_storageLocation option')->each(static fn (Crawler $option): string => $option->text()));
        $this->client->submitForm('Enregistrer', ['equipment[storageLocation]' => (string) $shed->id, 'equipment[locationDetail]' => 'Rack 01']);
        $this->client->followRedirect();
        self::assertSelectorTextContains('dl a[href="'.$this->url('/emplacements/'.$shed->id).'"]', 'Hangar');
        self::assertSelectorTextContains('dl', 'Hangar, Rack 01');

        $this->client->submitForm('Ajouter l’unité', ['equipment_unit[label]' => 'M2', 'equipment_unit[storageLocation]' => (string) $trailer->id]);
        $this->client->followRedirect();
        self::assertSame(['Celui du matériel', 'Remorque'], $this->unitPlaces());

        $this->client->request('GET', $this->url('/materiel/'.$equipment->id.'/units/'.$unit->id.'/modifier'));
        $this->client->submitForm('Enregistrer', ['equipment_unit_edit[locationDetail]' => 'Rack 02']);
        $this->client->followRedirect();
        self::assertSame(['Hangar, Rack 02', 'Remorque'], $this->unitPlaces());

        $crawler = $this->client->request('GET', $this->url('/materiel/'.$equipment->id.'/units/'.$unit->id.'/modifier'));
        self::assertSame('Rack 02', $crawler->filter('#equipment_unit_edit_locationDetail')->attr('value'));
        $this->client->submitForm('Enregistrer', ['equipment_unit_edit[storageLocation]' => (string) $trailer->id, 'equipment_unit_edit[locationDetail]' => '']);
        $this->client->followRedirect();
        self::assertSame(['Remorque', 'Remorque'], $this->unitPlaces());
    }

    #[TestWith(['edit', 'equipment'])]
    #[TestWith(['units', 'equipment_unit'])]
    #[TestWith(['units/{unit}/modifier', 'equipment_unit_edit'])]
    public function testTheFormsRefuseALocationOfAnotherAssociation(string $path, string $form): void
    {
        $this->logInMember();
        $equipment = $this->equipment(ProcessingMode::Pooled, 'Gilets', ['unitLabels' => ['M1']]);
        $other = StorageLocationFactory::createOne(['name' => 'Local']);

        $this->client->request('POST', $this->url('/materiel/'.$equipment->id.'/'.str_replace('{unit}', (string) $equipment->units()[0]->id, $path)), [$form => [
            'name' => 'Gilets',
            'inventoryEntryDate' => '2024-03-15',
            'label' => 'M2',
            'state' => 'in_service',
            'storageLocation' => (string) $other->id,
            '_token' => 'csrf-token',
        ]], server: ['HTTP_ORIGIN' => 'http://localhost']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorExists('.field--invalid #'.$form.'_storageLocation');
        $this->em->clear();
        $equipment = self::getContainer()->get(EquipmentRepository::class)->get($this->association->id, $equipment->id);
        self::assertCount(1, $equipment->units());
        self::assertSame([null, null], [$equipment->storageLocation, $equipment->units()[0]->storageLocation]);
    }

    private function logInAdmin(): void
    {
        $this->client->loginUser(UserFactory::new()->associationAdmin()->create(['association' => $this->association]));
    }

    private function logInMember(): void
    {
        $this->client->loginUser(UserFactory::createOne(['association' => $this->association]));
    }

    private function location(string $name): StorageLocation
    {
        return StorageLocationFactory::createOne(['association' => $this->association, 'name' => $name]);
    }

    private function category(ProcessingMode $processingMode): Category
    {
        return CategoryFactory::createOne(['association' => $this->association, 'processingMode' => $processingMode]);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function equipment(ProcessingMode $processingMode, string $name, array $attributes = []): Equipment
    {
        return EquipmentFactory::createOne(['category' => $this->category($processingMode), 'name' => $name] + $attributes);
    }

    /**
     * @return list<string> the names of the locations of the association
     */
    private function names(): array
    {
        $this->em->clear();

        return array_map(static fn (StorageLocation $location): string => $location->name, self::getContainer()->get(StorageLocationRepository::class)->listByAssociation($this->association->id));
    }

    /**
     * @return list<list<string>>
     */
    private static function rows(Crawler $crawler): array
    {
        return $crawler->filter('main tbody tr')->each(static fn (Crawler $row): array => $row->filter('td')->each(static fn (Crawler $cell): string => $cell->text()));
    }

    /**
     * @return list<array{string, string}> the first and the last cell of each row
     */
    private static function namesAndPlaces(Crawler $crawler): array
    {
        return array_map(static fn (array $row): array => [$row[0], $row[\count($row) - 1]], self::rows($crawler));
    }

    /**
     * @return list<string> the location column of the units
     */
    private function unitPlaces(): array
    {
        return $this->client->getCrawler()->filter('table.units td[data-label="Emplacement"]')->each(static fn (Crawler $cell): string => $cell->text());
    }

    private function url(string $path): string
    {
        return '/'.$this->association->slug->value.$path;
    }
}
