<?php
declare(strict_types=1);

namespace App\Tests\Unit\Domain\InventoryBook;

use App\Domain\InventoryBook\CategorySection;
use App\Domain\InventoryBook\EquipmentEntry;
use App\Domain\InventoryBook\InventoryBook;
use App\Domain\Model\Association;
use App\Domain\Model\Category;
use App\Domain\Model\Equipment;
use App\Domain\Model\EquipmentState;
use App\Domain\Model\EquipmentUnit;
use App\Domain\Model\Maintenance;
use App\Domain\Model\MaintenanceOperation;
use App\Domain\Model\ProcessingMode;
use App\Domain\Service\SlugGenerator;
use App\Domain\ValueObject\EquipmentDetails;
use App\Domain\ValueObject\PerformedOperation;
use App\Domain\ValueObject\Performer;
use App\Domain\ValueObject\Slug;
use Finite\StateMachine;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

#[CoversClass(InventoryBook::class)]
#[CoversClass(CategorySection::class)]
#[CoversClass(EquipmentEntry::class)]
final class InventoryBookTest extends TestCase
{
    use ClockSensitiveTrait;

    private Association $association;
    private StateMachine $stateMachine;

    protected function setUp(): void
    {
        $slugGenerator = self::createStub(SlugGenerator::class);
        $slugGenerator->method('generate')->willReturn(new Slug('club-de-voile'));
        $this->association = Association::register('Club de voile', $slugGenerator);
        $this->stateMachine = new StateMachine();
        self::mockTime('2017-03-01 10:00:00');
    }

    public function testItGroupsTheEquipmentByCategoryInTheGivenOrder(): void
    {
        $boats = $this->category('Bateaux', ProcessingMode::Individual);
        $buoys = $this->category('Bouées', ProcessingMode::Quantity);
        $newmatic = $this->individual($boats, 'Newmatic', 100_000);
        $semi = $this->individual($boats, 'Semi-rigide', 50_000);
        $marks = Equipment::quantity($buoys, self::details('Bouées de parcours', 4_000), 6, EquipmentState::InService);

        $book = InventoryBook::of([$newmatic, $semi, $marks], [], []);

        self::assertSame(
            [['Bateaux', ['Newmatic', 'Semi-rigide']], ['Bouées', ['Bouées de parcours']]],
            array_map(static fn (CategorySection $section): array => [$section->category->name, array_map(static fn (EquipmentEntry $entry): string => $entry->equipment->name, $section->entries)], $book->sections),
        );
        self::assertSame(150_000, $book->sections[0]->valuation?->totalPriceAtArrival);
        self::assertSame(24_000, $book->sections[1]->entries[0]->valuation?->totalPriceAtArrival);
        self::assertSame(174_000, $book->valuation->totalPriceAtArrival);
        self::assertSame(3, $book->equipmentCount);
        self::assertSame(8, $book->itemCount);
        self::assertFalse($book->hasPlannedItems);
    }

    public function testItLeavesOutTheDecommissionedEquipmentAndUnits(): void
    {
        $boats = $this->category('Bateaux', ProcessingMode::Individual);
        $vests = $this->category('Gilets', ProcessingMode::Pooled);
        $retiredBoat = $this->individual($boats, 'Vieux zodiac', 10_000);
        $retiredBoat->applyTransition($this->stateMachine, EquipmentState::DECOMMISSION);
        $sizeM = Equipment::pooled($vests, self::details('Gilets M', 5_000));
        $sizeM->addUnit('M1', EquipmentState::InService);
        $m2 = $sizeM->addUnit('M2', EquipmentState::InService);
        $sizeM->applyUnitTransition($this->stateMachine, $m2->id, EquipmentState::DECOMMISSION);
        $sizeL = Equipment::pooled($vests, self::details('Gilets L', 5_000));
        $l1 = $sizeL->addUnit('L1', EquipmentState::InService);
        $sizeL->applyUnitTransition($this->stateMachine, $l1->id, EquipmentState::DECOMMISSION);
        $sizeS = Equipment::pooled($vests, self::details('Gilets S', 5_000));

        $book = InventoryBook::of([$retiredBoat, $sizeL, $sizeM, $sizeS], [], []);

        // The category of the decommissioned boat is left out. A pooled equipment with no unit stays.
        self::assertCount(1, $book->sections);
        self::assertSame(['Gilets M', 'Gilets S'], array_map(static fn (EquipmentEntry $entry): string => $entry->equipment->name, $book->sections[0]->entries));
        self::assertSame(['M1'], array_map(static fn (EquipmentUnit $unit): string => $unit->label, $book->sections[0]->entries[0]->units));
        self::assertSame(2, $book->equipmentCount);
        self::assertSame(1, $book->itemCount);
    }

    public function testThePlannedItemsAreInTheBookButNotInTheTotals(): void
    {
        $boats = $this->category('Bateaux', ProcessingMode::Individual);
        $vests = $this->category('Gilets', ProcessingMode::Pooled);
        $planned = Equipment::individual($boats, self::details('Futur bateau', 100_000), null, EquipmentState::Planned);
        $sizeM = Equipment::pooled($vests, self::details('Gilets M', 5_000));
        $sizeM->addUnit('M1', EquipmentState::InService);
        $sizeM->addUnit('M2', EquipmentState::Planned);

        $book = InventoryBook::of([$planned, $sizeM], [], []);

        self::assertNull($book->sections[0]->valuation);
        self::assertNull($book->sections[0]->entries[0]->valuation);
        self::assertTrue($book->sections[0]->entries[0]->hasPlannedItems);
        self::assertSame(5_000, $book->sections[1]->entries[0]->valuation?->totalPriceAtArrival);
        self::assertSame(2, $book->sections[1]->entries[0]->itemCount);
        self::assertSame(5_000, $book->valuation->totalPriceAtArrival);
        self::assertSame(2, $book->equipmentCount);
        self::assertSame(3, $book->itemCount);
        self::assertTrue($book->hasPlannedItems);
    }

    public function testItAttachesTheMaintenanceToItsEquipmentExceptTheOneOfADecommissionedUnit(): void
    {
        $boats = $this->category('Bateaux', ProcessingMode::Individual);
        $vests = $this->category('Gilets', ProcessingMode::Pooled);
        $newmatic = $this->individual($boats, 'Newmatic', 100_000);
        $sizeM = Equipment::pooled($vests, self::details('Gilets M', 5_000));
        $m1 = $sizeM->addUnit('M1', EquipmentState::InService);
        $m2 = $sizeM->addUnit('M2', EquipmentState::InService);
        $oilChange = $this->maintenance($newmatic, null, 'Vidange');
        $strap = $this->maintenance($sizeM, $m1, 'Sangle');
        $buckle = $this->maintenance($sizeM, $m2, 'Boucle');
        $plugs = MaintenanceOperation::plan($newmatic, null, 'Bougies', new \DateTimeImmutable('2017-04-01'));
        $review = MaintenanceOperation::plan($sizeM, null, 'Révision', new \DateTimeImmutable('2017-04-01'));
        $m2Review = MaintenanceOperation::plan($sizeM, $m2, 'Révision M2', new \DateTimeImmutable('2017-04-01'));
        $sizeM->applyUnitTransition($this->stateMachine, $m2->id, EquipmentState::DECOMMISSION);

        $book = InventoryBook::of([$newmatic, $sizeM], [$oilChange, $strap, $buckle], [$plugs, $review, $m2Review]);

        self::assertSame([$oilChange], $book->sections[0]->entries[0]->maintenances);
        self::assertSame([$plugs], $book->sections[0]->entries[0]->planned);
        self::assertSame([$strap], $book->sections[1]->entries[0]->maintenances);
        self::assertSame([$review], $book->sections[1]->entries[0]->planned);
    }

    private function category(string $name, ProcessingMode $processingMode): Category
    {
        return new Category($this->association, $name, $processingMode);
    }

    private function individual(Category $category, string $name, int $priceAtArrival): Equipment
    {
        return Equipment::individual($category, self::details($name, $priceAtArrival), null, EquipmentState::InService);
    }

    private function maintenance(Equipment $equipment, ?EquipmentUnit $unit, string $operation): Maintenance
    {
        return Maintenance::record($equipment, $unit, new \DateTimeImmutable('2017-01-10'), Performer::named('Yohan'), null, [], [new PerformedOperation($operation)]);
    }

    private static function details(string $name, int $priceAtArrival): EquipmentDetails
    {
        return new EquipmentDetails($name, new \DateTimeImmutable('2015-02-15'), priceAtArrival: $priceAtArrival);
    }
}
