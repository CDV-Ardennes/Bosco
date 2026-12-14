<?php
declare(strict_types=1);

namespace App\Tests\Unit\Domain\Valuation;

use App\Domain\Model\Association;
use App\Domain\Model\Category;
use App\Domain\Model\Equipment;
use App\Domain\Model\EquipmentState;
use App\Domain\Model\ProcessingMode;
use App\Domain\Service\SlugGenerator;
use App\Domain\Valuation\AssociationValuation;
use App\Domain\Valuation\CategoryValuation;
use App\Domain\Valuation\EquipmentValuation;
use App\Domain\ValueObject\EquipmentDetails;
use App\Domain\ValueObject\Slug;
use App\Domain\ValueObject\YearlyDecrease;
use Finite\StateMachine;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

#[CoversClass(AssociationValuation::class)]
#[CoversClass(CategoryValuation::class)]
#[CoversClass(EquipmentValuation::class)]
final class AssociationValuationTest extends TestCase
{
    use ClockSensitiveTrait;

    private Association $association;

    protected function setUp(): void
    {
        $slugGenerator = self::createStub(SlugGenerator::class);
        $slugGenerator->method('generate')->willReturn(new Slug('club-de-voile'));
        $this->association = Association::register('Club de voile', $slugGenerator);
        // Two full years after the entry date of self::details().
        self::mockTime('2017-03-01 10:00:00');
    }

    public function testAnIndividualEquipmentCountsOneItem(): void
    {
        $boat = Equipment::individual($this->category(ProcessingMode::Individual), self::details(100_000, '10'), null, EquipmentState::InService);

        $row = EquipmentValuation::of($boat);

        self::assertNotNull($row);
        self::assertSame(1, $row->quantity);
        self::assertSame(100_000, $row->totalPriceAtArrival);
        self::assertSame(80_000, $row->totalCurrentValue);
        self::assertTrue($row->complete);
    }

    public function testAQuantityEquipmentMultipliesTheValueOfOneItemByTheQuantity(): void
    {
        $cones = Equipment::quantity($this->category(ProcessingMode::Quantity), self::details(1_999, '12,5'), 10, EquipmentState::InService);

        $row = EquipmentValuation::of($cones);

        self::assertNotNull($row);
        self::assertSame(10, $row->quantity);
        self::assertSame(19_990, $row->totalPriceAtArrival);
        // 25 % of 19.99 € is 4.9975 €: one item is worth 14.99 €, rounded before the multiplication.
        self::assertSame(14_990, $row->totalCurrentValue);
    }

    public function testAPooledEquipmentAddsTheOwnPriceOfEachUnitOrThePriceOfTheEquipment(): void
    {
        $lasers = Equipment::pooled($this->category(ProcessingMode::Pooled), self::details(100_000, '10'));
        $lasers->addUnit('1', EquipmentState::InService);
        $lasers->addUnit('2', EquipmentState::InService, 50_000);
        $lasers->addUnit('3', EquipmentState::InService);

        $row = EquipmentValuation::of($lasers);

        self::assertNotNull($row);
        self::assertSame(3, $row->quantity);
        self::assertSame(250_000, $row->totalPriceAtArrival);
        self::assertSame(200_000, $row->totalCurrentValue);
        self::assertTrue($row->complete);
    }

    public function testAPooledEquipmentWithNoPriceCountsTheUnitsThatHaveOne(): void
    {
        $lasers = Equipment::pooled($this->category(ProcessingMode::Pooled), self::details(null, '10'));
        $lasers->addUnit('1', EquipmentState::InService);
        $lasers->addUnit('2', EquipmentState::InService, 50_000);

        $row = EquipmentValuation::of($lasers);

        self::assertNotNull($row);
        self::assertSame(2, $row->quantity);
        self::assertSame(50_000, $row->totalPriceAtArrival);
        self::assertSame(40_000, $row->totalCurrentValue);
        self::assertFalse($row->complete);
    }

    public function testPlannedAndDecommissionedItemsDontCount(): void
    {
        $stateMachine = new StateMachine();
        $lasers = Equipment::pooled($this->category(ProcessingMode::Pooled), self::details(100_000));
        $lasers->addUnit('1', EquipmentState::InService);
        $lasers->addUnit('2', EquipmentState::Planned);
        $retired = $lasers->addUnit('3', EquipmentState::InService);
        $lasers->applyUnitTransition($stateMachine, $retired->id, EquipmentState::DECOMMISSION);
        $broken = $lasers->addUnit('4', EquipmentState::InService);
        $lasers->applyUnitTransition($stateMachine, $broken->id, EquipmentState::PUT_OUT_OF_SERVICE);
        $planned = Equipment::individual($this->category(ProcessingMode::Individual), self::details(100_000), null, EquipmentState::Planned);
        $decommissioned = Equipment::quantity($this->category(ProcessingMode::Quantity), self::details(100), 5, EquipmentState::InService);
        $decommissioned->applyTransition($stateMachine, EquipmentState::DECOMMISSION);

        $row = EquipmentValuation::of($lasers);

        self::assertNotNull($row);
        self::assertSame(2, $row->quantity);
        self::assertSame(200_000, $row->totalPriceAtArrival);
        self::assertNull(EquipmentValuation::of($planned));
        self::assertNull(EquipmentValuation::of($decommissioned));
    }

    public function testAPooledEquipmentWithNoCountedUnitIsLeftOut(): void
    {
        $lasers = Equipment::pooled($this->category(ProcessingMode::Pooled), self::details(100_000));
        $lasers->addUnit('1', EquipmentState::Planned);

        self::assertNull(EquipmentValuation::of($lasers));
        self::assertNull(EquipmentValuation::of(Equipment::pooled($this->category(ProcessingMode::Pooled), self::details(100_000))));
    }

    public function testAnEquipmentWithNoPriceIsListedWithItsQuantityAndAddsNothing(): void
    {
        $cones = Equipment::quantity($this->category(ProcessingMode::Quantity), self::details(null), 10, EquipmentState::InService);

        $row = EquipmentValuation::of($cones);

        self::assertNotNull($row);
        self::assertSame(10, $row->quantity);
        self::assertSame(0, $row->totalPriceAtArrival);
        self::assertSame(0, $row->totalCurrentValue);
        self::assertFalse($row->complete);
    }

    public function testTheAssociationTotalsGroupTheRowsByCategoryAndCountTheIncompleteRows(): void
    {
        $boats = $this->category(ProcessingMode::Individual, 'Bateaux');
        $cones = $this->category(ProcessingMode::Quantity, 'Cônes');
        $empty = $this->category(ProcessingMode::Individual, 'Habitables');
        $laser = Equipment::individual($boats, self::details(100_000, '10'), null, EquipmentState::InService);
        $zodiac = Equipment::individual($boats, self::details(null), null, EquipmentState::InService);
        $orange = Equipment::quantity($cones, self::details(1_000), 3, EquipmentState::InService);
        $planned = Equipment::individual($empty, self::details(500_000), null, EquipmentState::Planned);

        $valuation = AssociationValuation::of([$laser, $zodiac, $orange, $planned]);

        self::assertCount(2, $valuation->categories);
        [$boatRows, $coneRows] = $valuation->categories;
        self::assertSame($boats, $boatRows->category);
        self::assertSame([$laser, $zodiac], array_map(static fn (EquipmentValuation $row): Equipment => $row->equipment, $boatRows->rows));
        self::assertSame(100_000, $boatRows->totalPriceAtArrival);
        self::assertSame(80_000, $boatRows->totalCurrentValue);
        self::assertSame($cones, $coneRows->category);
        self::assertSame(3_000, $coneRows->totalPriceAtArrival);
        self::assertSame(3_000, $coneRows->totalCurrentValue);
        self::assertSame(103_000, $valuation->totalPriceAtArrival);
        self::assertSame(83_000, $valuation->totalCurrentValue);
        self::assertSame(1, $valuation->incompleteCount);
    }

    public function testAnAssociationWithNoEquipmentHasNoCategoryAndNoValue(): void
    {
        $valuation = AssociationValuation::of([]);

        self::assertSame([], $valuation->categories);
        self::assertSame(0, $valuation->totalPriceAtArrival);
        self::assertSame(0, $valuation->totalCurrentValue);
        self::assertSame(0, $valuation->incompleteCount);
    }

    private function category(ProcessingMode $processingMode, string $name = 'Catégorie'): Category
    {
        return new Category($this->association, $name, $processingMode);
    }

    private static function details(?int $priceAtArrival, ?string $yearlyDecrease = null): EquipmentDetails
    {
        return new EquipmentDetails(
            'Matériel',
            new \DateTimeImmutable('2015-02-15'),
            priceAtArrival: $priceAtArrival,
            yearlyDecrease: null === $yearlyDecrease ? null : new YearlyDecrease($yearlyDecrease),
        );
    }
}
