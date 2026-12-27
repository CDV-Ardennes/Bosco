<?php
declare(strict_types=1);

namespace App\Tests\Integration\Infrastructure\Repository;

use App\Domain\Exception\EquipmentException;
use App\Domain\Model\Association;
use App\Domain\Model\AttributeType;
use App\Domain\Model\Category;
use App\Domain\Model\Equipment;
use App\Domain\Model\EquipmentState;
use App\Domain\Model\EquipmentUnit;
use App\Domain\Model\ProcessingMode;
use App\Domain\Model\StorageLocation;
use App\Domain\Repository\AssociationRepository;
use App\Domain\Repository\CategoryRepository;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\Repository\EquipmentSearch;
use App\Domain\Repository\StorageLocationRepository;
use App\Domain\Service\SlugGenerator;
use App\Domain\ValueObject\AttributeDefinition;
use App\Domain\ValueObject\EquipmentDetails;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\EquipmentId;
use App\Domain\ValueObject\ManufacturingYear;
use App\Domain\ValueObject\ShortCode;
use App\Domain\ValueObject\YearlyDecrease;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Finite\StateMachine;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class DoctrineEquipmentRepositoryTest extends KernelTestCase
{
    use ClockSensitiveTrait;

    private EquipmentRepository $repository;
    private CategoryRepository $categoryRepository;
    private AssociationRepository $associationRepository;
    private StorageLocationRepository $storageLocationRepository;
    private SlugGenerator $slugGenerator;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->repository = self::getContainer()->get(EquipmentRepository::class);
        $this->categoryRepository = self::getContainer()->get(CategoryRepository::class);
        $this->associationRepository = self::getContainer()->get(AssociationRepository::class);
        $this->storageLocationRepository = self::getContainer()->get(StorageLocationRepository::class);
        $this->slugGenerator = self::getContainer()->get(SlugGenerator::class);
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testItRoundTripsAQuantityEquipment(): void
    {
        // The columns store whole seconds.
        self::mockTime('2026-12-11 10:00:00');
        $category = $this->category($this->association('Club de voile'), ProcessingMode::Quantity);
        $shed = $this->location($category->association, 'Hangar');
        $equipment = Equipment::quantity(
            $category,
            new EquipmentDetails('Plots', new \DateTimeImmutable('2024-03-15'), new ManufacturingYear('2022'), 'Orange', $shed, 'Rack 01', 'PLT-01', 1990, new YearlyDecrease('12,5'), 2490),
            24,
            EquipmentState::Planned,
        );
        $this->repository->save($equipment);
        $this->em->clear();

        $loaded = $this->repository->get(new AssociationId((string) $category->association->id), new EquipmentId((string) $equipment->id));

        self::assertNotSame($equipment, $loaded);
        self::assertEquals($equipment->id, $loaded->id);
        self::assertSame((string) $category->id, (string) $loaded->category->id);
        self::assertSame((string) $category->association->id, (string) $loaded->association->id);
        self::assertSame(ProcessingMode::Quantity, $loaded->category->processingMode);
        self::assertSame('Plots', $loaded->name);
        self::assertEquals(new \DateTimeImmutable('2024-03-15'), $loaded->inventoryEntryDate);
        self::assertSame('2022', $loaded->manufacturingYear?->value);
        self::assertSame('Orange', $loaded->notes);
        self::assertSame('Hangar', $loaded->storageLocation?->name);
        self::assertSame('Rack 01', $loaded->locationDetail);
        self::assertSame('PLT-01', $loaded->internalReference);
        self::assertSame(1990, $loaded->priceAtArrival);
        self::assertSame(1250, $loaded->yearlyDecrease?->hundredths);
        self::assertSame('12.50', $loaded->yearlyDecrease->value);
        self::assertSame(2490, $loaded->estimatedReplacementPrice);
        self::assertSame(24, $loaded->quantity);
        self::assertSame(EquipmentState::Planned, $loaded->state);
        self::assertEquals($equipment->createdAt, $loaded->createdAt);
        self::assertEquals($equipment->updatedAt, $loaded->updatedAt);
    }

    public function testItRoundTripsAPooledEquipmentWithItsUnits(): void
    {
        $category = $this->category($this->association('Club de voile'), ProcessingMode::Pooled);
        $equipment = Equipment::pooled($category, self::details('Gilets'));
        $m2 = $equipment->addUnit('M2', EquipmentState::InService);
        $m1 = $equipment->addUnit('M1', EquipmentState::Planned, 4500);
        $this->repository->save($equipment);
        $this->em->clear();

        $loaded = $this->repository->get($category->association->id, $equipment->id);

        self::assertNull($loaded->state);
        self::assertSame(['M1', 'M2'], array_map(static fn ($unit): string => $unit->label, $loaded->units()));
        self::assertSame(EquipmentState::Planned, $loaded->unit($m1->id)->state);
        self::assertSame(4500, $loaded->unit($m1->id)->priceAtArrival);
        self::assertNull($loaded->unit($m2->id)->priceAtArrival);
    }

    public function testItRoundTripsTheAttributeDefinitionsAndValues(): void
    {
        $category = $this->category($this->association('Club de voile'), ProcessingMode::Pooled);
        $sail = AttributeDefinition::create('Taille de voile', AttributeType::Text);
        $battens = AttributeDefinition::create('Lattes', AttributeType::Number);
        $category->defineAttributes([$sail, $battens]);
        $this->categoryRepository->save($category);
        $equipment = Equipment::pooled($category, self::details('Lasers'));
        $equipment->changeAttributeValues([(string) $sail->id => 'Radial', (string) $battens->id => '3,5']);
        $unit = $equipment->addUnit('207653', EquipmentState::InService, attributeValues: [(string) $sail->id => 'Standard']);
        $this->repository->save($equipment);
        $this->em->clear();

        $loaded = $this->repository->get($category->association->id, $equipment->id);

        self::assertEquals([$sail, $battens], $loaded->category->attributes);
        self::assertSame([(string) $sail->id => 'Radial', (string) $battens->id => 3.5], $loaded->attributeValues->toArray());
        self::assertSame([(string) $sail->id => 'Standard'], $loaded->unit($unit->id)->attributeValues->toArray());
        self::assertSame([], $this->em->getUnitOfWork()->getEntityChangeSet($loaded), 'A loaded equipment has no change.');
    }

    public function testItSavesTheTransitionsOfAUnitAndItsRemoval(): void
    {
        $category = $this->category($this->association('Club de voile'), ProcessingMode::Pooled);
        $equipment = Equipment::pooled($category, self::details('Gilets'));
        $m1 = $equipment->addUnit('M1', EquipmentState::InService);
        $m2 = $equipment->addUnit('M2', EquipmentState::InService);
        $this->repository->save($equipment);

        $equipment->applyUnitTransition(new StateMachine(), $m1->id, EquipmentState::PUT_OUT_OF_SERVICE);
        $equipment->removeUnit($m2->id);
        $this->repository->save($equipment);
        $this->em->clear();

        $loaded = $this->repository->get($category->association->id, $equipment->id);
        self::assertSame(['M1'], array_map(static fn ($unit): string => $unit->label, $loaded->units()));
        self::assertSame(EquipmentState::OutOfService, $loaded->unit($m1->id)->state);
        self::assertSame(1, $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM equipment_unit'));
    }

    public function testAnEquipmentOfAnotherAssociationIsNotFound(): void
    {
        $equipment = $this->equipment($this->category($this->association('Club de voile')), 'Plots');
        $other = $this->association('Club de tennis');

        $this->expectException(EquipmentException::class);

        $this->repository->get($other->id, $equipment->id);
    }

    public function testItListsTheEquipmentOfOneAssociationSortedByName(): void
    {
        $association = $this->association('Club de voile');
        $plots = $this->category($association, ProcessingMode::Quantity, 'Plots');
        $boats = $this->category($association, ProcessingMode::Individual, 'Bateaux');
        $this->equipment($plots, 'Plots orange');
        $this->equipment($boats, 'Laser');
        $this->equipment($plots, 'Cônes');
        $this->equipment($this->category($this->association('Club de tennis')), 'Balles');

        self::assertSame(['Cônes', 'Laser', 'Plots orange'], self::names($this->repository->listByAssociation($association->id)));
        self::assertSame(['Cônes', 'Plots orange'], self::names($this->repository->listByAssociation($association->id, $plots->id)));
    }

    public function testItListsTheEquipmentForTheValuationSortedByCategoryThenByNameWithTheirUnits(): void
    {
        $association = $this->association('Club de voile');
        $vests = $this->category($association, ProcessingMode::Pooled, 'Gilets');
        $boats = $this->category($association, ProcessingMode::Individual, 'Bateaux');
        $this->equipment($vests, 'Gilets M');
        $this->equipment($boats, 'Laser');
        $this->equipment($boats, 'Bombard');
        $tribord = Equipment::pooled($vests, self::details('Gilets L'));
        $tribord->addUnit('L1', EquipmentState::InService);
        $tribord->addUnit('L2', EquipmentState::InService);
        $this->repository->save($tribord);
        $this->equipment($this->category($this->association('Club de tennis')), 'Balles');
        $this->em->clear();

        $list = $this->repository->listForValuation($association->id);

        self::assertSame(['Bombard', 'Laser', 'Gilets L', 'Gilets M'], self::names($list));
        self::assertSame(['L1', 'L2'], array_map(static fn ($unit): string => $unit->label, $list[2]->units()));
    }

    public function testItPaginatesTheEquipmentOfOneAssociationSortedByName(): void
    {
        $association = $this->association('Club de voile');
        $plots = $this->category($association, ProcessingMode::Quantity, 'Plots');
        $boats = $this->category($association, ProcessingMode::Individual, 'Bateaux');
        $this->equipment($plots, 'Plots orange');
        $this->equipment($boats, 'Laser');
        $this->equipment($plots, 'Cônes');
        $this->equipment($plots, 'Haies');
        $this->equipment($this->category($this->association('Club de tennis')), 'Balles');

        $page = $this->repository->search($association->id, new EquipmentSearch(null), 2, 2);
        self::assertSame(4, $page->getNbResults());
        self::assertSame(2, $page->getNbPages());
        self::assertSame(['Laser', 'Plots orange'], self::names(iterator_to_array($page->getCurrentPageResults(), false)));

        $page = $this->repository->search($association->id, new EquipmentSearch($plots->id), 1, 2);
        self::assertSame(3, $page->getNbResults());
        self::assertSame(['Cônes', 'Haies'], self::names(iterator_to_array($page->getCurrentPageResults(), false)));
    }

    public function testItSearchesTheEquipmentOfOneAssociation(): void
    {
        $association = $this->association('Club de voile');
        $jackets = $this->category($association, ProcessingMode::Pooled, 'Gilets');
        $boats = $this->category($association, ProcessingMode::Individual, 'Bateaux');
        $vests = $this->equipment($jackets, 'Gilets M');
        $vests->addUnit('M4', EquipmentState::InService);
        $vests->addUnit('M5', EquipmentState::Planned);
        $this->repository->save($vests);
        $this->equipment($jackets, 'Gilets L')->addUnit('L1', EquipmentState::InService);
        $laser = $this->equipment($boats, 'Laser 100%');
        $laser->changeSerialNumber('LSR-42');
        $this->repository->save($laser);
        $this->equipment($boats, 'Optimist');
        $other = $this->equipment($this->category($this->association('Club de tennis'), ProcessingMode::Pooled), 'Gilets M');
        $other->addUnit('M4', EquipmentState::Planned);
        $this->repository->save($other);

        $search = fn (EquipmentSearch $search): array => self::names(iterator_to_array($this->repository->search($association->id, $search, 1, 10)->getCurrentPageResults(), false));

        self::assertSame(['Gilets L', 'Gilets M', 'Laser 100%', 'Optimist'], $search(new EquipmentSearch()));
        self::assertSame(['Laser 100%', 'Optimist'], $search(new EquipmentSearch(categoryId: $boats->id)));
        self::assertSame(['Gilets L', 'Gilets M'], $search(new EquipmentSearch(processingMode: ProcessingMode::Pooled)));
        self::assertSame(['Gilets M'], $search(new EquipmentSearch(state: EquipmentState::Planned)), 'A pooled equipment matches the state of one of its units.');
        self::assertSame(['Gilets M'], $search(new EquipmentSearch(query: 'm4')), 'The query searches the unit labels.');
        self::assertSame(['Laser 100%'], $search(new EquipmentSearch(query: 'lsr')), 'The query searches the serial number.');
        self::assertSame(['Laser 100%'], $search(new EquipmentSearch(query: '100%')), 'The query escapes the wildcards of LIKE.');
        self::assertSame([], $search(new EquipmentSearch(query: '_')));
    }

    public function testTheSearchMatchesTheAttributeValuesOfTheEquipmentAndOfTheirUnits(): void
    {
        $association = $this->association('Club de voile');
        $boats = $this->category($association, ProcessingMode::Pooled, 'Bateaux moteur');
        $serial = AttributeDefinition::create('N° de série moteur', AttributeType::Text);
        $boats->defineAttributes([$serial]);
        $this->categoryRepository->save($boats);
        $newmatic = $this->equipment($boats, 'Newmatic 360 25 CV');
        $newmatic->changeAttributeValues([(string) $serial->id => '1R029555']);
        $this->repository->save($newmatic);
        $fleet = $this->equipment($boats, 'Flotte');
        $fleet->addUnit('B1', EquipmentState::InService, attributeValues: [(string) $serial->id => '1R044748']);
        $this->repository->save($fleet);
        $this->equipment($boats, 'Le semi');

        $search = fn (string $query): array => self::names(iterator_to_array($this->repository->search($association->id, new EquipmentSearch(query: $query), 1, 10)->getCurrentPageResults(), false));

        self::assertSame(['Newmatic 360 25 CV'], $search('1r029555'));
        self::assertSame(['Flotte'], $search('1R044748'), 'The query searches the attribute values of the units.');
        self::assertSame([], $search(substr((string) $serial->id, 0, 8)), 'The query doesn\'t search the attribute ids.');
    }

    public function testTheLocationFilterAndTheSearchReadThePlacesOfTheEquipmentAndOfTheirUnits(): void
    {
        $association = $this->association('Club de voile');
        $jackets = $this->category($association, ProcessingMode::Pooled, 'Gilets');
        $shed = $this->location($association, 'Hangar');
        $sailLoft = $this->location($association, 'Voilerie');
        $trailer = $this->location($association, 'Remorque');
        $empty = $this->location($association, 'Local');
        $inShed = new EquipmentDetails('Gilets M', new \DateTimeImmutable('2024-03-15'), storageLocation: $shed, locationDetail: 'Rack 01');
        // Every unit in another location than the equipment: the equipment is found in both.
        $medium = Equipment::pooled($jackets, $inShed);
        $medium->addUnit('M1', EquipmentState::InService, storageLocation: $trailer, locationDetail: 'Coffre avant');
        $medium->addUnit('M2', EquipmentState::InService, storageLocation: $trailer);
        $this->repository->save($medium);
        $large = $this->equipment($jackets, 'Gilets L');
        $large->addUnit('L1', EquipmentState::InService, storageLocation: $sailLoft);
        $large->addUnit('L2', EquipmentState::InService);
        $large->addUnit('L3', EquipmentState::InService, storageLocation: $trailer);
        $this->repository->save($large);
        $this->equipment($this->category($association, ProcessingMode::Quantity, 'Plots'), 'Plots');

        $search = fn (EquipmentSearch $search): array => self::names(iterator_to_array($this->repository->search($association->id, $search, 1, 10)->getCurrentPageResults(), false));

        self::assertSame(['Gilets M'], $search(new EquipmentSearch(storageLocationId: $shed->id)));
        self::assertSame(['Gilets L'], $search(new EquipmentSearch(storageLocationId: $sailLoft->id)));
        self::assertSame(['Gilets L', 'Gilets M'], $search(new EquipmentSearch(storageLocationId: $trailer->id)));
        self::assertSame([], $search(new EquipmentSearch(storageLocationId: $empty->id)));

        self::assertSame(['Gilets M'], $search(new EquipmentSearch(query: 'hangar')));
        self::assertSame(['Gilets M'], $search(new EquipmentSearch(query: 'RACK 01')));
        self::assertSame(['Gilets M'], $search(new EquipmentSearch(query: 'coffre')), 'The query searches the details of the units.');
        self::assertSame(['Gilets L', 'Gilets M'], $search(new EquipmentSearch(query: 'remorque')), 'The query searches the locations of the units.');

        $counts = $this->storageLocationRepository->countEquipment($association->id);
        foreach ([$shed, $sailLoft, $trailer, $empty] as $location) {
            self::assertCount($counts[(string) $location->id] ?? 0, $search(new EquipmentSearch(storageLocationId: $location->id)), $location->name);
        }
        self::assertSame(
            [1, 1, 3, 0],
            array_map(fn (StorageLocation $location): int => $this->repository->countItemsInStorageLocation($association->id, $location->id), [$shed, $sailLoft, $trailer, $empty]),
            'The items are the equipment and the units that reference the location.',
        );
        $otherAssociation = $this->association('Club de tennis');
        self::assertSame(0, $this->repository->countItemsInStorageLocation($otherAssociation->id, $trailer->id));
        self::assertSame([], $this->storageLocationRepository->countEquipment($otherAssociation->id));
    }

    /**
     * The foreign keys on the locations have no ON DELETE action, and the association deletes its locations.
     */
    public function testDeletingAnAssociationDeletesItsLocationsInUse(): void
    {
        $association = $this->association('Club de voile');
        $shed = $this->location($association, 'Hangar');
        $vests = $this->equipment($this->category($association, ProcessingMode::Pooled), 'Gilets');
        $vests->describe(new EquipmentDetails('Gilets', new \DateTimeImmutable('2024-03-15'), storageLocation: $shed));
        $vests->addUnit('M1', EquipmentState::InService, storageLocation: $shed);
        $this->repository->save($vests);
        $this->em->clear();

        $this->associationRepository->remove($this->associationRepository->get($association->id));

        self::assertSame([0, 0, 0], array_map(
            fn (string $table): mixed => $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM '.$table),
            ['storage_location', 'equipment', 'equipment_unit'],
        ));
    }

    public function testTheDatabaseRefusesToDeleteALocationInUse(): void
    {
        $association = $this->association('Club de voile');
        $shed = $this->location($association, 'Hangar');
        $vests = $this->equipment($this->category($association, ProcessingMode::Pooled), 'Gilets');
        $vests->addUnit('M1', EquipmentState::InService, storageLocation: $shed);
        $this->repository->save($vests);

        $this->expectException(ForeignKeyConstraintViolationException::class);

        $this->storageLocationRepository->remove($shed);
    }

    public function testACategoryOfAnotherAssociationFiltersNothingIn(): void
    {
        $association = $this->association('Club de voile');
        $this->equipment($this->category($association), 'Plots');
        $otherCategory = $this->category($this->association('Club de tennis'));
        $this->equipment($otherCategory, 'Balles');

        self::assertSame([], $this->repository->listByAssociation($association->id, $otherCategory->id));
    }

    public function testItTellsWhetherACategoryHasEquipment(): void
    {
        $association = $this->association('Club de voile');
        $used = $this->category($association, ProcessingMode::Quantity, 'Plots');
        $empty = $this->category($association, ProcessingMode::Quantity, 'Balles');
        $this->equipment($used, 'Plots orange');

        self::assertTrue($this->repository->existsInCategory($association->id, $used->id));
        self::assertFalse($this->repository->existsInCategory($association->id, $empty->id));
        self::assertFalse($this->repository->existsInCategory($this->association('Club de tennis')->id, $used->id));
    }

    public function testItRemovesAnEquipmentAndItsUnits(): void
    {
        $association = $this->association('Club de voile');
        $equipment = Equipment::pooled($this->category($association, ProcessingMode::Pooled), self::details('Gilets'));
        $equipment->addUnit('M1', EquipmentState::InService);
        $this->repository->save($equipment);
        $kept = $this->equipment($this->category($association, ProcessingMode::Quantity, 'Plots'), 'Plots');

        $this->repository->remove($equipment);

        self::assertSame([$kept], $this->repository->listByAssociation($association->id));
        self::assertSame(0, $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM equipment_unit'));
    }

    public function testDeletingACategoryDeletesItsEquipmentAndTheirUnits(): void
    {
        $association = $this->association('Club de voile');
        $category = $this->category($association, ProcessingMode::Pooled, 'Gilets');
        $equipment = Equipment::pooled($category, self::details('Gilets'));
        $equipment->addUnit('M1', EquipmentState::InService);
        $this->repository->save($equipment);
        $this->equipment($this->category($association, ProcessingMode::Quantity, 'Plots'), 'Plots');
        $this->em->clear();

        $this->categoryRepository->remove($this->categoryRepository->get($association->id, $category->id));

        $connection = $this->em->getConnection();
        self::assertSame(['Plots'], $connection->fetchFirstColumn('SELECT name FROM equipment'));
        self::assertSame(0, $connection->fetchOne('SELECT COUNT(*) FROM equipment_unit'));
    }

    public function testItGetsAnEquipmentByItsShortCodeInAnyAssociation(): void
    {
        $this->equipmentWithUnits($this->association('Club de voile'), 'Gilets', 'M1');
        $code = $this->equipmentWithUnits($this->association('Club d’aviron'), 'Pagaies', 'P1')->shortCode;
        $this->em->clear();

        $equipment = $this->repository->getByShortCode($code);

        self::assertSame('Pagaies', $equipment->name);
        self::assertSame('club-d-aviron', $equipment->association->slug->value);
    }

    public function testItFailsToGetAnEquipmentByAnUnknownShortCode(): void
    {
        $code = $this->equipmentWithUnits($this->association('Club de voile'), 'Gilets', 'M1')->shortCode;
        $unknown = new ShortCode('000000' === $code->value ? '000001' : '000000');

        $this->expectException(EquipmentException::class);

        $this->repository->getByShortCode($unknown);
    }

    public function testItDrawsANewShortCodeWhenTheCodeOfTheEquipmentIsTaken(): void
    {
        $association = $this->association('Club de voile');
        $saved = $this->equipmentWithUnits($association, 'Gilets', 'M1');
        $equipment = Equipment::pooled($this->category($association, ProcessingMode::Pooled, 'Pagaies'), self::details('Pagaies'));
        new \ReflectionProperty(Equipment::class, 'shortCode')->setValue($equipment, $saved->shortCode);

        $this->repository->save($equipment);

        self::assertNotSame($saved->shortCode->value, $equipment->shortCode->value);
        self::assertSame(2, $this->em->getConnection()->fetchOne('SELECT COUNT(DISTINCT short_code) FROM equipment'));
    }

    public function testASavedEquipmentKeepsItsShortCode(): void
    {
        $equipment = $this->equipmentWithUnits($this->association('Club de voile'), 'Gilets', 'M1');
        $code = $equipment->shortCode->value;

        $equipment->addUnit('M2', EquipmentState::InService);
        $this->repository->save($equipment);
        $this->em->clear();

        self::assertSame($code, $this->repository->get($equipment->association->id, $equipment->id)->shortCode->value);
    }

    public function testItGetsAUnitByItsShortCodeInAnyAssociation(): void
    {
        $this->equipmentWithUnits($this->association('Club de voile'), 'Gilets', 'M1');
        $other = $this->equipmentWithUnits($this->association('Club d’aviron'), 'Pagaies', 'P1');
        $code = $other->units()[0]->shortCode;
        $this->em->clear();

        $unit = $this->repository->getUnitByShortCode($code);

        self::assertSame('P1', $unit->label);
        self::assertSame('Pagaies', $unit->equipment->name);
        self::assertSame('club-d-aviron', $unit->equipment->association->slug->value);
    }

    public function testItFailsToGetAnUnknownShortCode(): void
    {
        $code = $this->equipmentWithUnits($this->association('Club de voile'), 'Gilets', 'M1')->units()[0]->shortCode;
        $unknown = new ShortCode('000000' === $code->value ? '000001' : '000000');

        $this->expectException(EquipmentException::class);

        $this->repository->getUnitByShortCode($unknown);
    }

    public function testItDrawsANewShortCodeWhenTheCodeIsTaken(): void
    {
        $association = $this->association('Club de voile');
        $taken = $this->equipmentWithUnits($association, 'Gilets', 'M1')->units()[0]->shortCode;
        $equipment = Equipment::pooled($this->category($association, ProcessingMode::Pooled, 'Pagaies'), self::details('Pagaies'));
        $first = $equipment->addUnit('P1', EquipmentState::InService);
        $second = $equipment->addUnit('P2', EquipmentState::InService);
        self::forceShortCode($first, $taken);
        self::forceShortCode($second, $taken);

        $this->repository->save($equipment);

        $codes = [$taken->value, $first->shortCode->value, $second->shortCode->value];
        self::assertSame($codes, array_unique($codes), 'Each new unit whose code is taken, by a saved unit or by another new unit, gets a new code.');
        self::assertSame(3, $this->em->getConnection()->fetchOne('SELECT COUNT(DISTINCT short_code) FROM equipment_unit'));
    }

    public function testASavedUnitKeepsItsShortCode(): void
    {
        $equipment = $this->equipmentWithUnits($this->association('Club de voile'), 'Gilets', 'M1');
        $code = $equipment->units()[0]->shortCode->value;

        $equipment->addUnit('M2', EquipmentState::InService);
        $this->repository->save($equipment);
        $this->em->clear();

        $loaded = $this->repository->get($equipment->association->id, $equipment->id);
        self::assertSame($code, $loaded->units()[0]->shortCode->value);
    }

    private function equipmentWithUnits(Association $association, string $name, string ...$labels): Equipment
    {
        $equipment = Equipment::pooled($this->category($association, ProcessingMode::Pooled, $name), self::details($name));
        foreach ($labels as $label) {
            $equipment->addUnit($label, EquipmentState::InService);
        }
        $this->repository->save($equipment);

        return $equipment;
    }

    /**
     * Gives the unit a code that is already taken, as random_int() could.
     */
    private static function forceShortCode(EquipmentUnit $unit, ShortCode $code): void
    {
        new \ReflectionProperty(EquipmentUnit::class, 'shortCode')->setValue($unit, $code);
    }

    private function association(string $name): Association
    {
        $association = Association::register($name, $this->slugGenerator);
        $this->associationRepository->save($association);

        return $association;
    }

    private function category(Association $association, ProcessingMode $processingMode = ProcessingMode::Quantity, string $name = 'Catégorie'): Category
    {
        $category = new Category($association, $name, $processingMode);
        $this->categoryRepository->save($category);

        return $category;
    }

    private function location(Association $association, string $name): StorageLocation
    {
        $location = new StorageLocation($association, $name);
        $this->storageLocationRepository->save($location);

        return $location;
    }

    private function equipment(Category $category, string $name): Equipment
    {
        $equipment = match ($category->processingMode) {
            ProcessingMode::Quantity => Equipment::quantity($category, self::details($name), 1, EquipmentState::InService),
            ProcessingMode::Pooled => Equipment::pooled($category, self::details($name)),
            ProcessingMode::Individual => Equipment::individual($category, self::details($name), null, EquipmentState::InService),
        };
        $this->repository->save($equipment);

        return $equipment;
    }

    private static function details(string $name): EquipmentDetails
    {
        return new EquipmentDetails($name, new \DateTimeImmutable('2024-03-15'));
    }

    /**
     * @param list<Equipment> $equipment
     *
     * @return list<string>
     */
    private static function names(array $equipment): array
    {
        return array_map(static fn (Equipment $item): string => $item->name, $equipment);
    }
}
