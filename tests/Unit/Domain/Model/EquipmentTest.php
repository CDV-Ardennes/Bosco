<?php
declare(strict_types=1);

namespace App\Tests\Unit\Domain\Model;

use App\Domain\Exception\EquipmentException;
use App\Domain\Exception\ValueObjectException;
use App\Domain\Model\Association;
use App\Domain\Model\AttributeType;
use App\Domain\Model\Category;
use App\Domain\Model\Equipment;
use App\Domain\Model\EquipmentState;
use App\Domain\Model\EquipmentUnit;
use App\Domain\Model\ProcessingMode;
use App\Domain\Model\StorageLocation;
use App\Domain\Service\SlugGenerator;
use App\Domain\ValueObject\AttributeDefinition;
use App\Domain\ValueObject\EquipmentDetails;
use App\Domain\ValueObject\Id\EquipmentUnitId;
use App\Domain\ValueObject\ManufacturingYear;
use App\Domain\ValueObject\ShortCode;
use App\Domain\ValueObject\Slug;
use App\Domain\ValueObject\YearlyDecrease;
use Finite\StateMachine;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

#[CoversClass(Equipment::class)]
#[CoversClass(EquipmentUnit::class)]
final class EquipmentTest extends TestCase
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
    }

    public function testAQuantityEquipmentIsCreatedInTheAssociationOfItsCategory(): void
    {
        self::mockTime('2026-12-11 10:00:00');
        $category = $this->category(ProcessingMode::Quantity);

        $equipment = Equipment::quantity($category, self::details(), 24, EquipmentState::Planned);

        self::assertSame($this->association, $equipment->association);
        self::assertSame((string) $this->association->id, (string) $equipment->association->id);
        self::assertSame($category, $equipment->category);
        self::assertSame((string) $category->id, (string) $equipment->category->id);
        self::assertSame(ProcessingMode::Quantity, $equipment->category->processingMode);
        self::assertSame('Plots', $equipment->name);
        self::assertEquals(new \DateTimeImmutable('2024-03-15'), $equipment->inventoryEntryDate);
        self::assertSame('2022', $equipment->manufacturingYear?->value);
        self::assertSame('Orange', $equipment->notes);
        self::assertSame('Rack 01', $equipment->locationDetail);
        self::assertSame('PLT-01', $equipment->internalReference);
        self::assertSame(1990, $equipment->priceAtArrival);
        self::assertNull($equipment->yearlyDecrease);
        self::assertNull($equipment->estimatedReplacementPrice);
        self::assertSame(24, $equipment->quantity);
        self::assertSame(EquipmentState::Planned, $equipment->state);
        self::assertNull($equipment->serialNumber);
        self::assertSame([], $equipment->units());
        self::assertEquals(new \DateTimeImmutable('2026-12-11 10:00:00'), $equipment->createdAt);
        self::assertEquals(new \DateTimeImmutable('2026-12-11 10:00:00'), $equipment->updatedAt);
    }

    #[TestWith([0])]
    #[TestWith([-3])]
    public function testAQuantityEquipmentRejectsAQuantityBelowOne(int $quantity): void
    {
        $this->expectExceptionObject(EquipmentException::invalidQuantity());

        Equipment::quantity($this->category(ProcessingMode::Quantity), self::details(), $quantity, EquipmentState::InService);
    }

    public function testAPooledEquipmentHasNoStateAndNoQuantity(): void
    {
        $equipment = Equipment::pooled($this->category(ProcessingMode::Pooled), self::details());

        self::assertSame(ProcessingMode::Pooled, $equipment->category->processingMode);
        self::assertNull($equipment->state);
        self::assertNull($equipment->quantity);
        self::assertSame([], $equipment->units());
    }

    #[TestWith([' AB-123-CD ', 'AB-123-CD'])]
    #[TestWith(['  ', null])]
    #[TestWith([null, null])]
    public function testAnIndividualEquipmentHasAnOptionalSerialNumber(?string $serialNumber, ?string $expected): void
    {
        $equipment = Equipment::individual($this->category(ProcessingMode::Individual), self::details(), $serialNumber, EquipmentState::InService);

        self::assertSame($expected, $equipment->serialNumber);
        self::assertSame(EquipmentState::InService, $equipment->state);
        self::assertNull($equipment->quantity);
    }

    public function testAnEquipmentOfEachModeGetsAShortCode(): void
    {
        $equipment = [
            Equipment::quantity($this->category(ProcessingMode::Quantity), self::details(), 24, EquipmentState::InService),
            Equipment::pooled($this->category(ProcessingMode::Pooled), self::details()),
            Equipment::individual($this->category(ProcessingMode::Individual), self::details(), null, EquipmentState::InService),
        ];

        foreach ($equipment as $item) {
            self::assertMatchesRegularExpression('/^'.ShortCode::PATTERN.'$/', $item->shortCode->value);
        }
    }

    public function testItIsCreatedOnlyWithTheNamedConstructorOfTheModeOfItsCategory(): void
    {
        $this->expectException(EquipmentException::class);

        Equipment::individual($this->category(ProcessingMode::Pooled), self::details(), null, EquipmentState::InService);
    }

    #[TestWith([EquipmentState::InMaintenance])]
    #[TestWith([EquipmentState::Decommissioned])]
    public function testItStartsOnlyInAnInitialState(EquipmentState $state): void
    {
        $this->expectExceptionObject(EquipmentException::invalidInitialState($state));

        Equipment::quantity($this->category(ProcessingMode::Quantity), self::details(), 1, $state);
    }

    #[TestWith([EquipmentState::Planned])]
    #[TestWith([EquipmentState::InService])]
    #[TestWith([EquipmentState::Missing])]
    #[TestWith([EquipmentState::OutOfService])]
    public function testItStartsInAnyInitialState(EquipmentState $state): void
    {
        $equipment = Equipment::individual($this->category(ProcessingMode::Individual), self::details(), null, $state);

        self::assertSame($state, $equipment->state);
        self::assertNull($equipment->statusComment);
    }

    public function testAnEquipmentThatStartsOutOfServiceTakesAStatusComment(): void
    {
        $equipment = Equipment::quantity($this->category(ProcessingMode::Quantity), self::details(), 2, EquipmentState::OutOfService, '  Pieds cassés.  ');

        self::assertSame('Pieds cassés.', $equipment->statusComment);
    }

    #[TestWith([EquipmentState::Planned])]
    #[TestWith([EquipmentState::InService])]
    #[TestWith([EquipmentState::Missing])]
    public function testOnlyAnEquipmentThatStartsOutOfServiceTakesAStatusComment(EquipmentState $state): void
    {
        $this->expectExceptionObject(EquipmentException::statusCommentNotAllowedInState($state));

        Equipment::individual($this->category(ProcessingMode::Individual), self::details(), null, $state, 'Pieds cassés.');
    }

    public function testAUnitStartsMissingOrOutOfServiceWithNotes(): void
    {
        $equipment = Equipment::pooled($this->category(ProcessingMode::Pooled), self::details());

        $missing = $equipment->addUnit('EFV8', EquipmentState::Missing, notes: "  bleu, S\nMANQUANT 2021  ");
        $broken = $equipment->addUnit('XS2', EquipmentState::OutOfService, statusComment: 'Grignotée au torse.');

        self::assertSame(EquipmentState::Missing, $missing->state);
        self::assertSame("bleu, S\nMANQUANT 2021", $missing->notes);
        self::assertNull($missing->statusComment);
        self::assertSame('Grignotée au torse.', $broken->statusComment);
        self::assertNull($broken->notes);
    }

    public function testOnlyAUnitThatStartsOutOfServiceTakesAStatusComment(): void
    {
        $equipment = Equipment::pooled($this->category(ProcessingMode::Pooled), self::details());

        $this->expectExceptionObject(EquipmentException::statusCommentNotAllowedInState(EquipmentState::Missing));

        $equipment->addUnit('M1', EquipmentState::Missing, statusComment: 'Perdue.');
    }

    public function testItIsDescribed(): void
    {
        $clock = self::mockTime('2026-12-11 10:00:00');
        $equipment = Equipment::quantity($this->category(ProcessingMode::Quantity), self::details(), 24, EquipmentState::InService);
        $clock->sleep(3600);

        $equipment->describe(new EquipmentDetails('Plots lestés', new \DateTimeImmutable('2025-01-02')));

        self::assertSame('Plots lestés', $equipment->name);
        self::assertEquals(new \DateTimeImmutable('2025-01-02'), $equipment->inventoryEntryDate);
        self::assertNull($equipment->manufacturingYear);
        self::assertNull($equipment->notes);
        self::assertNull($equipment->storageLocation);
        self::assertNull($equipment->locationDetail);
        self::assertNull($equipment->internalReference);
        self::assertNull($equipment->priceAtArrival);
        self::assertEquals(new \DateTimeImmutable('2026-12-11 10:00:00'), $equipment->createdAt);
        self::assertEquals(new \DateTimeImmutable('2026-12-11 11:00:00'), $equipment->updatedAt);
    }

    public function testTheQuantityOfAQuantityEquipmentChanges(): void
    {
        $clock = self::mockTime('2026-12-11 10:00:00');
        $equipment = Equipment::quantity($this->category(ProcessingMode::Quantity), self::details(), 24, EquipmentState::InService);
        $clock->sleep(60);

        $equipment->changeQuantity(30);

        self::assertSame(30, $equipment->quantity);
        self::assertEquals(new \DateTimeImmutable('2026-12-11 10:01:00'), $equipment->updatedAt);
    }

    public function testOnlyAQuantityEquipmentHasAQuantity(): void
    {
        $equipment = Equipment::individual($this->category(ProcessingMode::Individual), self::details(), null, EquipmentState::InService);

        $this->expectException(EquipmentException::class);

        $equipment->changeQuantity(2);
    }

    public function testTheSerialNumberOfAnIndividualEquipmentChanges(): void
    {
        $equipment = Equipment::individual($this->category(ProcessingMode::Individual), self::details(), 'AB-123-CD', EquipmentState::InService);

        $equipment->changeSerialNumber(' EF-456-GH ');
        self::assertSame('EF-456-GH', $equipment->serialNumber);

        $equipment->changeSerialNumber('');
        self::assertNull($equipment->serialNumber);
    }

    public function testOnlyAnIndividualEquipmentHasASerialNumber(): void
    {
        $equipment = Equipment::quantity($this->category(ProcessingMode::Quantity), self::details(), 1, EquipmentState::InService);

        $this->expectException(EquipmentException::class);

        $equipment->changeSerialNumber('AB-123-CD');
    }

    public function testItFollowsTheLifecycle(): void
    {
        $clock = self::mockTime('2026-12-11 10:00:00');
        $equipment = Equipment::individual($this->category(ProcessingMode::Individual), self::details(), null, EquipmentState::Planned);

        $states = [];
        foreach ([
            EquipmentState::COMMISSION,
            EquipmentState::PUT_OUT_OF_SERVICE,
            EquipmentState::SEND_TO_MAINTENANCE,
            EquipmentState::RETURN_TO_SERVICE,
            EquipmentState::DECOMMISSION,
        ] as $transition) {
            $clock->sleep(60);
            $equipment->applyTransition($this->stateMachine, $transition);
            $states[] = $equipment->state;
        }

        self::assertSame([
            EquipmentState::InService,
            EquipmentState::OutOfService,
            EquipmentState::InMaintenance,
            EquipmentState::InService,
            EquipmentState::Decommissioned,
        ], $states);
        self::assertEquals(new \DateTimeImmutable('2026-12-11 10:05:00'), $equipment->updatedAt);
    }

    #[TestWith([EquipmentState::Planned, EquipmentState::PUT_OUT_OF_SERVICE])]
    #[TestWith([EquipmentState::InService, EquipmentState::COMMISSION])]
    #[TestWith([EquipmentState::InService, EquipmentState::RETURN_TO_SERVICE])]
    #[TestWith([EquipmentState::InService, 'unknown'])]
    public function testItRejectsATransitionThatTheStateDoesNotAllow(EquipmentState $state, string $transition): void
    {
        $equipment = Equipment::quantity($this->category(ProcessingMode::Quantity), self::details(), 1, $state);

        try {
            $equipment->applyTransition($this->stateMachine, $transition);
            self::fail('EquipmentException was not thrown');
        } catch (EquipmentException) {
            self::assertSame($state, $equipment->state);
        }
    }

    public function testADecommissionedEquipmentIsFinal(): void
    {
        $equipment = Equipment::quantity($this->category(ProcessingMode::Quantity), self::details(), 1, EquipmentState::InService);
        $equipment->applyTransition($this->stateMachine, EquipmentState::DECOMMISSION);

        foreach (EquipmentState::getTransitions() as $transition) {
            self::assertFalse($this->stateMachine->can($equipment, $transition->getName()));
        }
    }

    public function testAPooledEquipmentHasNoStateTransition(): void
    {
        $equipment = Equipment::pooled($this->category(ProcessingMode::Pooled), self::details());

        $this->expectException(EquipmentException::class);

        $equipment->applyTransition($this->stateMachine, EquipmentState::DECOMMISSION);
    }

    public function testAPooledEquipmentGetsIdentifiedUnits(): void
    {
        $clock = self::mockTime('2026-12-11 10:00:00');
        $equipment = Equipment::pooled($this->category(ProcessingMode::Pooled), self::details());
        $clock->sleep(60);

        $m10 = $equipment->addUnit('M10', EquipmentState::InService);
        $m2 = $equipment->addUnit(' M2 ', EquipmentState::Planned);

        self::assertSame([$m2, $m10], $equipment->units());
        self::assertSame('M2', $m2->label);
        self::assertSame(EquipmentState::Planned, $m2->state);
        self::assertSame($equipment, $m2->equipment);
        self::assertSame($m2, $equipment->unit($m2->id));
        self::assertEquals(new \DateTimeImmutable('2026-12-11 10:01:00'), $equipment->updatedAt);
    }

    #[TestWith(['M1'])]
    #[TestWith(['m1'])]
    #[TestWith([' M1 '])]
    public function testAUnitLabelIsUniqueInTheEquipmentWithoutRegardToCase(string $label): void
    {
        $equipment = Equipment::pooled($this->category(ProcessingMode::Pooled), self::details());
        $equipment->addUnit('M1', EquipmentState::InService);

        self::assertTrue($equipment->hasUnitLabel($label));
        $this->expectExceptionObject(EquipmentException::duplicateUnitLabel());

        $equipment->addUnit($label, EquipmentState::InService);
    }

    #[TestWith(['M4'])]
    #[TestWith(['m4'])]
    #[TestWith([' M4 '])]
    public function testItFindsAUnitByItsLabelWithoutRegardToCase(string $label): void
    {
        $equipment = Equipment::pooled($this->category(ProcessingMode::Pooled), self::details());
        $equipment->addUnit('M3', EquipmentState::InService);
        $m4 = $equipment->addUnit('M4', EquipmentState::InService);

        self::assertSame($m4, $equipment->unitByLabel($label));
    }

    public function testAnUnknownUnitLabelIsNotFound(): void
    {
        $equipment = Equipment::pooled($this->category(ProcessingMode::Pooled), self::details());
        $equipment->addUnit('M4', EquipmentState::InService);

        $this->expectExceptionObject(EquipmentException::unitLabelNotFound($equipment->id, 'M5'));

        $equipment->unitByLabel(' M5 ');
    }

    public function testOnlyAPooledEquipmentFindsAUnitByItsLabel(): void
    {
        $equipment = Equipment::individual($this->category(ProcessingMode::Individual), self::details(), null, EquipmentState::InService);

        $this->expectException(EquipmentException::class);

        $equipment->unitByLabel('M4');
    }

    public function testTwoEquipmentCanHaveTheSameUnitLabel(): void
    {
        $category = $this->category(ProcessingMode::Pooled);
        $first = Equipment::pooled($category, self::details());
        $second = Equipment::pooled($category, self::details());
        $first->addUnit('M1', EquipmentState::InService);

        self::assertSame('M1', $second->addUnit('M1', EquipmentState::InService)->label);
    }

    #[TestWith([''])]
    #[TestWith(['  '])]
    public function testItRejectsAnEmptyUnitLabel(string $label): void
    {
        $equipment = Equipment::pooled($this->category(ProcessingMode::Pooled), self::details());

        $this->expectExceptionObject(EquipmentException::emptyUnitLabel());

        $equipment->addUnit($label, EquipmentState::InService);
    }

    public function testAUnitStartsOnlyInAnInitialState(): void
    {
        $equipment = Equipment::pooled($this->category(ProcessingMode::Pooled), self::details());

        $this->expectExceptionObject(EquipmentException::invalidInitialState(EquipmentState::InMaintenance));

        $equipment->addUnit('M1', EquipmentState::InMaintenance);
    }

    public function testOnlyAPooledEquipmentHasUnits(): void
    {
        $equipment = Equipment::quantity($this->category(ProcessingMode::Quantity), self::details(), 1, EquipmentState::InService);

        $this->expectException(EquipmentException::class);

        $equipment->addUnit('M1', EquipmentState::InService);
    }

    public function testAUnitIsRemoved(): void
    {
        $equipment = Equipment::pooled($this->category(ProcessingMode::Pooled), self::details());
        $removed = $equipment->addUnit('M1', EquipmentState::InService);
        $kept = $equipment->addUnit('M2', EquipmentState::InService);

        $equipment->removeUnit($removed->id);

        self::assertSame([$kept], $equipment->units());
        self::assertFalse($equipment->hasUnitLabel('M1'));
    }

    public function testAnUnknownUnitIsNotFound(): void
    {
        $equipment = Equipment::pooled($this->category(ProcessingMode::Pooled), self::details());
        $equipment->addUnit('M1', EquipmentState::InService);

        $this->expectException(EquipmentException::class);

        $equipment->removeUnit(EquipmentUnitId::create());
    }

    public function testEachUnitFollowsItsOwnLifecycle(): void
    {
        $clock = self::mockTime('2026-12-11 10:00:00');
        $equipment = Equipment::pooled($this->category(ProcessingMode::Pooled), self::details());
        $m1 = $equipment->addUnit('M1', EquipmentState::InService);
        $m2 = $equipment->addUnit('M2', EquipmentState::InService);
        $clock->sleep(60);

        $equipment->applyUnitTransition($this->stateMachine, $m2->id, EquipmentState::PUT_OUT_OF_SERVICE);

        self::assertSame(EquipmentState::InService, $m1->state);
        self::assertSame(EquipmentState::OutOfService, $m2->state);
        self::assertEquals(new \DateTimeImmutable('2026-12-11 10:00:00'), $m1->updatedAt);
        self::assertEquals(new \DateTimeImmutable('2026-12-11 10:01:00'), $m2->updatedAt);
        self::assertEquals(new \DateTimeImmutable('2026-12-11 10:01:00'), $equipment->updatedAt);
    }

    public function testAUnitRejectsATransitionThatItsStateDoesNotAllow(): void
    {
        $equipment = Equipment::pooled($this->category(ProcessingMode::Pooled), self::details());
        $unit = $equipment->addUnit('M1', EquipmentState::Planned);

        $this->expectException(EquipmentException::class);

        $equipment->applyUnitTransition($this->stateMachine, $unit->id, EquipmentState::RETURN_TO_SERVICE);
    }

    public function testItIsBroughtToATargetStateWithTheTransitionThatLeadsToIt(): void
    {
        $clock = self::mockTime('2026-12-11 10:00:00');
        $equipment = Equipment::individual($this->category(ProcessingMode::Individual), self::details(), null, EquipmentState::InService);
        $clock->sleep(60);

        $equipment->changeStateTo($this->stateMachine, EquipmentState::Missing);

        self::assertSame(EquipmentState::Missing, $equipment->state);
        self::assertEquals(new \DateTimeImmutable('2026-12-11 10:01:00'), $equipment->updatedAt);
    }

    public function testItDoesNothingWhenTheTargetStateIsTheCurrentState(): void
    {
        $clock = self::mockTime('2026-12-11 10:00:00');
        $equipment = Equipment::quantity($this->category(ProcessingMode::Quantity), self::details(), 24, EquipmentState::InService);
        $clock->sleep(60);

        $equipment->changeStateTo($this->stateMachine, EquipmentState::InService);

        self::assertSame(EquipmentState::InService, $equipment->state);
        self::assertEquals(new \DateTimeImmutable('2026-12-11 10:00:00'), $equipment->updatedAt);
    }

    public function testItRejectsATargetStateThatNoTransitionReaches(): void
    {
        $equipment = Equipment::individual($this->category(ProcessingMode::Individual), self::details(), null, EquipmentState::Planned);

        $this->expectException(EquipmentException::class);
        $this->expectExceptionMessage('No transition leads from the state "planned" to the state "out_of_service".');

        $equipment->changeStateTo($this->stateMachine, EquipmentState::OutOfService);
    }

    public function testAPooledEquipmentHasNoTargetState(): void
    {
        $equipment = Equipment::pooled($this->category(ProcessingMode::Pooled), self::details());

        $this->expectException(EquipmentException::class);

        $equipment->changeStateTo($this->stateMachine, EquipmentState::InService);
    }

    public function testAUnitIsBroughtToATargetState(): void
    {
        $equipment = Equipment::pooled($this->category(ProcessingMode::Pooled), self::details());
        $unit = $equipment->addUnit('M1', EquipmentState::InService);
        $equipment->applyUnitTransition($this->stateMachine, $unit->id, EquipmentState::SEND_TO_MAINTENANCE);

        $equipment->changeUnitStateTo($this->stateMachine, $unit->id, EquipmentState::OutOfService);
        self::assertSame(EquipmentState::OutOfService, $unit->state);

        $equipment->changeUnitStateTo($this->stateMachine, $unit->id, EquipmentState::OutOfService);
        self::assertSame(EquipmentState::OutOfService, $unit->state);

        $equipment->changeUnitStateTo($this->stateMachine, $unit->id, EquipmentState::Missing);
        $equipment->changeUnitStateTo($this->stateMachine, $unit->id, EquipmentState::InService);
        self::assertSame(EquipmentState::InService, $unit->state);
    }

    public function testAUnitRejectsATargetStateThatNoTransitionReaches(): void
    {
        $equipment = Equipment::pooled($this->category(ProcessingMode::Pooled), self::details());
        $unit = $equipment->addUnit('M1', EquipmentState::Planned);

        $this->expectException(EquipmentException::class);

        $equipment->changeUnitStateTo($this->stateMachine, $unit->id, EquipmentState::OutOfService);
    }

    public function testWithNoDecreaseTheCurrentValueIsThePriceAtArrival(): void
    {
        self::mockTime('2026-12-14 10:00:00');
        $equipment = Equipment::individual($this->category(ProcessingMode::Individual), self::priced('2015-02-15', 100_000), null, EquipmentState::InService);

        self::assertSame(100_000, $equipment->currentValue());
    }

    public function testWithNoPriceAtArrivalThereIsNoCurrentValue(): void
    {
        $equipment = Equipment::individual($this->category(ProcessingMode::Individual), self::priced('2015-02-15', null, '10'), null, EquipmentState::InService);

        self::assertNull($equipment->currentValue());
    }

    #[TestWith(['2016-02-14 23:59:59', 100_000], 'the day before the first anniversary')]
    #[TestWith(['2016-02-15 00:00:00', 90_000], 'the day of the first anniversary')]
    #[TestWith(['2017-02-15 08:00:00', 80_000], 'the second anniversary')]
    #[TestWith(['2025-02-15 08:00:00', 0], 'the tenth anniversary')]
    #[TestWith(['2030-06-01 08:00:00', 0], 'the floor at 0')]
    public function testTheCurrentValueLosesTheDecreaseOnEachAnniversaryOfTheInventoryEntryDate(string $now, int $expected): void
    {
        self::mockTime($now);
        $equipment = Equipment::quantity($this->category(ProcessingMode::Quantity), self::priced('2015-02-15', 100_000, '10'), 4, EquipmentState::InService);

        self::assertSame($expected, $equipment->currentValue());
    }

    public function testAUnitWithItsOwnPriceUsesTheDecreaseAndTheEntryDateOfItsEquipment(): void
    {
        self::mockTime('2017-03-01 10:00:00');
        $equipment = Equipment::pooled($this->category(ProcessingMode::Pooled), self::priced('2015-02-15', 100_000, '10'));

        $unit = $equipment->addUnit('M1', EquipmentState::InService, 50_000);

        self::assertSame(50_000, $unit->priceAtArrival);
        self::assertSame(50_000, $unit->effectivePriceAtArrival());
        self::assertSame(40_000, $unit->currentValue());
    }

    public function testAUnitWithNoPriceTakesThePriceOfItsEquipment(): void
    {
        self::mockTime('2017-03-01 10:00:00');
        $equipment = Equipment::pooled($this->category(ProcessingMode::Pooled), self::priced('2015-02-15', 100_000, '10'));

        $unit = $equipment->addUnit('M1', EquipmentState::InService);

        self::assertNull($unit->priceAtArrival);
        self::assertSame(100_000, $unit->effectivePriceAtArrival());
        self::assertSame(80_000, $unit->currentValue());
    }

    public function testAUnitHasNoCurrentValueWhenNeitherItNorItsEquipmentHasAPrice(): void
    {
        $equipment = Equipment::pooled($this->category(ProcessingMode::Pooled), self::priced('2015-02-15', null, '10'));

        self::assertNull($equipment->addUnit('M1', EquipmentState::InService)->currentValue());
    }

    public function testThePriceAtArrivalAndTheNotesOfAUnitChange(): void
    {
        $clock = self::mockTime('2026-12-11 10:00:00');
        $equipment = Equipment::pooled($this->category(ProcessingMode::Pooled), self::details());
        $unit = $equipment->addUnit('M1', EquipmentState::InService, notes: 'Taille M');
        $clock->sleep(60);

        $equipment->describeUnit($unit->id, 4500, '  Taille M, fermeture neuve  ');

        self::assertSame(4500, $unit->priceAtArrival);
        self::assertSame('Taille M, fermeture neuve', $unit->notes);
        self::assertEquals(new \DateTimeImmutable('2026-12-11 10:01:00'), $unit->updatedAt);
        self::assertEquals(new \DateTimeImmutable('2026-12-11 10:01:00'), $equipment->updatedAt);

        $equipment->describeUnit($unit->id, null, '   ');

        self::assertNull($unit->priceAtArrival);
        self::assertNull($unit->notes);
    }

    public function testAUnitRejectsANegativePriceAtArrival(): void
    {
        $equipment = Equipment::pooled($this->category(ProcessingMode::Pooled), self::details());

        $this->expectExceptionObject(EquipmentException::negativePriceAtArrival());

        $equipment->addUnit('M1', EquipmentState::InService, -1);
    }

    public function testTheNewPriceOfAUnitCannotBeNegative(): void
    {
        $equipment = Equipment::pooled($this->category(ProcessingMode::Pooled), self::details());
        $unit = $equipment->addUnit('M1', EquipmentState::InService);

        $this->expectExceptionObject(EquipmentException::negativePriceAtArrival());

        $equipment->describeUnit($unit->id, -1, null);
    }

    public function testTheTransitionsToMaintenanceAndOutOfServiceTakeAStatusComment(): void
    {
        $equipment = Equipment::individual($this->category(ProcessingMode::Individual), self::details(), null, EquipmentState::InService);

        $equipment->applyTransition($this->stateMachine, EquipmentState::SEND_TO_MAINTENANCE, '  Je resserre la vis de la barre.  ');
        self::assertSame('Je resserre la vis de la barre.', $equipment->statusComment);

        $equipment->applyTransition($this->stateMachine, EquipmentState::PUT_OUT_OF_SERVICE);
        self::assertNull($equipment->statusComment, 'A transition with no comment clears the previous one.');

        $equipment->applyTransition($this->stateMachine, EquipmentState::SEND_TO_MAINTENANCE, 'Pièce commandée.');
        $equipment->applyTransition($this->stateMachine, EquipmentState::RETURN_TO_SERVICE);
        self::assertNull($equipment->statusComment);

        $equipment->applyTransition($this->stateMachine, EquipmentState::PUT_OUT_OF_SERVICE, ' ');
        self::assertNull($equipment->statusComment, 'An empty comment is no comment.');
    }

    public function testTheOtherTransitionsRefuseAStatusComment(): void
    {
        $equipment = Equipment::individual($this->category(ProcessingMode::Individual), self::details(), null, EquipmentState::InService);
        $equipment->applyTransition($this->stateMachine, EquipmentState::SEND_TO_MAINTENANCE, 'Pièce commandée.');

        try {
            $equipment->applyTransition($this->stateMachine, EquipmentState::RETURN_TO_SERVICE, 'Réparé.');
            self::fail('The comment is refused.');
        } catch (EquipmentException $e) {
            self::assertSame('The transition "return_to_service" takes no status comment. Only send_to_maintenance and put_out_of_service take one.', $e->getMessage());
        }

        self::assertSame([EquipmentState::InMaintenance, 'Pièce commandée.'], [$equipment->state, $equipment->statusComment]);
    }

    public function testAUnitHasItsOwnStatusComment(): void
    {
        $equipment = Equipment::pooled($this->category(ProcessingMode::Pooled), self::details());
        $m1 = $equipment->addUnit('M1', EquipmentState::InService);
        $m2 = $equipment->addUnit('M2', EquipmentState::InService);

        $equipment->applyUnitTransition($this->stateMachine, $m1->id, EquipmentState::PUT_OUT_OF_SERVICE, 'Sangle déchirée.');

        self::assertSame('Sangle déchirée.', $m1->statusComment);
        self::assertNull($m2->statusComment);
        self::assertNull($equipment->statusComment);

        $this->expectException(EquipmentException::class);
        $equipment->applyUnitTransition($this->stateMachine, $m1->id, EquipmentState::RETURN_TO_SERVICE, 'Recousue.');
    }

    public function testATargetStateThatAcceptsACommentReplacesItEvenWithNoStateChange(): void
    {
        $clock = self::mockTime('2026-12-11 10:00:00');
        $equipment = Equipment::individual($this->category(ProcessingMode::Individual), self::details(), null, EquipmentState::InService);

        $equipment->changeStateTo($this->stateMachine, EquipmentState::OutOfService, 'Coque fissurée.');
        self::assertSame('Coque fissurée.', $equipment->statusComment);

        $clock->sleep(60);
        $equipment->changeStateTo($this->stateMachine, EquipmentState::OutOfService);
        self::assertSame('Coque fissurée.', $equipment->statusComment, 'No comment and no state change: nothing changes.');
        self::assertEquals(new \DateTimeImmutable('2026-12-11 10:00:00'), $equipment->updatedAt);

        $equipment->changeStateTo($this->stateMachine, EquipmentState::OutOfService, 'Coque fissurée à l’étrave.');
        self::assertSame('Coque fissurée à l’étrave.', $equipment->statusComment);
        self::assertEquals(new \DateTimeImmutable('2026-12-11 10:01:00'), $equipment->updatedAt);

        $equipment->changeStateTo($this->stateMachine, EquipmentState::InService, 'Réparée.');
        self::assertNull($equipment->statusComment, 'A target state that takes no comment ignores it, and the transition clears it.');
    }

    public function testAUnitTargetStateReplacesItsStatusComment(): void
    {
        $equipment = Equipment::pooled($this->category(ProcessingMode::Pooled), self::details());
        $unit = $equipment->addUnit('M1', EquipmentState::InService);

        $equipment->changeUnitStateTo($this->stateMachine, $unit->id, EquipmentState::OutOfService, 'Clips HS.');
        $equipment->changeUnitStateTo($this->stateMachine, $unit->id, EquipmentState::OutOfService, 'Clips et sangle HS.');
        self::assertSame('Clips et sangle HS.', $unit->statusComment);

        $equipment->changeUnitStateTo($this->stateMachine, $unit->id, EquipmentState::Missing, 'Introuvable.');
        self::assertNull($unit->statusComment);
    }

    public function testItSetsTheValuesOfTheAttributesOfItsCategory(): void
    {
        $clock = self::mockTime('2026-12-11 10:00:00');
        [$category, $brand, $power] = $this->motorBoats(ProcessingMode::Individual);
        $equipment = Equipment::individual($category, self::details(), null, EquipmentState::InService);
        $clock->sleep(60);

        $equipment->changeAttributeValues([(string) $brand->id => ' Mercury ', (string) $power->id => '25']);

        self::assertSame([(string) $brand->id => 'Mercury', (string) $power->id => 25], $equipment->attributeValues->toArray());
        self::assertEquals(new \DateTimeImmutable('2026-12-11 10:01:00'), $equipment->updatedAt);

        $equipment->changeAttributeValues([(string) $power->id => '']);

        self::assertSame([(string) $brand->id => 'Mercury'], $equipment->attributeValues->toArray());
    }

    public function testItRefusesAValueOfTheWrongType(): void
    {
        [$category, , $power] = $this->motorBoats(ProcessingMode::Individual);
        $equipment = Equipment::individual($category, self::details(), null, EquipmentState::InService);

        $this->expectException(ValueObjectException::class);

        $equipment->changeAttributeValues([(string) $power->id => '25 CV']);
    }

    public function testItRefusesAnAttributeOfAnotherCategory(): void
    {
        [$category] = $this->motorBoats(ProcessingMode::Individual);
        $equipment = Equipment::individual($category, self::details(), null, EquipmentState::InService);
        $other = AttributeDefinition::create('Taille de voile', AttributeType::Text);

        $this->expectExceptionObject(EquipmentException::unknownAttribute((string) $other->id));

        $equipment->changeAttributeValues([(string) $other->id => 'Radial']);
    }

    public function testAUnitKeepsItsOwnValueApartFromTheValueOfTheEquipment(): void
    {
        [$category, $sail] = $this->motorBoats(ProcessingMode::Pooled);
        $equipment = Equipment::pooled($category, self::details());
        $equipment->changeAttributeValues([(string) $sail->id => 'Radial']);
        $standard = $equipment->addUnit('207653', EquipmentState::InService, attributeValues: [(string) $sail->id => 'Standard']);
        $radial = $equipment->addUnit('207665', EquipmentState::InService);

        self::assertSame('Standard', $standard->attributeValues->get((string) $sail->id));
        self::assertSame('Radial', $equipment->attributeValues->get((string) $sail->id));
        self::assertNull($radial->attributeValues->get((string) $sail->id));

        $equipment->changeUnitAttributeValues($standard->id, [(string) $sail->id => null]);

        self::assertNull($standard->attributeValues->get((string) $sail->id));
    }

    public function testOnlyAPooledEquipmentHasUnitValues(): void
    {
        [$category, $brand] = $this->motorBoats(ProcessingMode::Individual);
        $equipment = Equipment::individual($category, self::details(), null, EquipmentState::InService);

        $this->expectException(EquipmentException::class);

        $equipment->changeUnitAttributeValues(EquipmentUnitId::create(), [(string) $brand->id => 'Mercury']);
    }

    public function testAChangeOfTheAttributesRemovesAndConvertsTheValuesOfTheEquipmentAndOfItsUnits(): void
    {
        [$category, $brand, $power] = $this->motorBoats(ProcessingMode::Pooled);
        $equipment = Equipment::pooled($category, self::details());
        $equipment->changeAttributeValues([(string) $brand->id => 'Mercury', (string) $power->id => 25]);
        $unit = $equipment->addUnit('M1', EquipmentState::InService, attributeValues: [(string) $brand->id => 'Tohatsu', (string) $power->id => 12.5]);
        $other = $equipment->addUnit('M2', EquipmentState::InService, attributeValues: [(string) $brand->id => 'Yamaha']);

        $change = $category->defineAttributes([new AttributeDefinition($power->id, 'Puissance', AttributeType::Text)]);

        self::assertSame(3, $equipment->countDroppedBy($change));
        self::assertSame(3, $equipment->applyAttributeChange($change));
        self::assertSame([(string) $power->id => '25'], $equipment->attributeValues->toArray());
        self::assertSame([(string) $power->id => '12,5'], $unit->attributeValues->toArray());
        self::assertTrue($other->attributeValues->isEmpty());
    }

    public function testAConversionDropsTheValuesThatDoNotMatchTheNewType(): void
    {
        [$category, $brand] = $this->motorBoats(ProcessingMode::Individual);
        $equipment = Equipment::individual($category, self::details(), null, EquipmentState::InService);
        $equipment->changeAttributeValues([(string) $brand->id => 'Mercury']);

        $change = $category->defineAttributes([new AttributeDefinition($brand->id, 'Marque', AttributeType::Number)]);

        self::assertSame(1, $equipment->applyAttributeChange($change));
        self::assertTrue($equipment->attributeValues->isEmpty());
    }

    /**
     * @param array{?string, ?string} $own      the own location and detail of the unit
     * @param array{?string, ?string} $expected the effective location and detail
     */
    #[TestWith([[null, null], ['Voilerie', 'Rack 01']], 'without its own place')]
    #[TestWith([['Remorque', null], ['Remorque', null]], 'with its own location, the detail of the equipment does not apply')]
    #[TestWith([['Remorque', 'Coffre'], ['Remorque', 'Coffre']], 'with its own location and detail')]
    #[TestWith([[null, 'Rack 02'], ['Voilerie', 'Rack 02']], 'with its own detail only')]
    #[TestWith([['Voilerie', null], ['Voilerie', null]], 'with the same location as its own')]
    public function testAUnitTakesThePlaceOfItsEquipmentUnlessItHasItsOwn(array $own, array $expected): void
    {
        $equipment = $this->storedIn('Voilerie', 'Rack 01');
        $unit = $equipment->addUnit('M1', EquipmentState::InService);

        $equipment->placeUnit($unit->id, null === $own[0] ? null : new StorageLocation($this->association, $own[0]), $own[1]);

        self::assertSame($expected, [$unit->effectiveStorageLocation()?->name, $unit->effectiveLocationDetail()]);
    }

    public function testAUnitOfAnEquipmentWithoutAPlaceHasNone(): void
    {
        $unit = Equipment::pooled($this->category(ProcessingMode::Pooled), new EquipmentDetails('Gilets', new \DateTimeImmutable('2024-03-15')))->addUnit('M1', EquipmentState::InService);

        self::assertNull($unit->effectiveStorageLocation());
        self::assertNull($unit->effectiveLocationDetail());
    }

    public function testItListsItsLocationsAndTheUnitsOfEachOne(): void
    {
        $equipment = $this->storedIn('Voilerie');
        $sailLoft = $equipment->storageLocation;
        \assert(null !== $sailLoft);
        self::assertSame([$sailLoft], $equipment->storageLocations(), 'Without units, the location is the one of the equipment.');

        $trailer = new StorageLocation($this->association, 'Remorque');
        $equipment->addUnit('M1', EquipmentState::InService, storageLocation: $trailer);
        self::assertSame([$trailer], $equipment->storageLocations(), 'With units, the locations are where they are.');

        $equipment->addUnit('M3', EquipmentState::InService);
        $equipment->addUnit('M2', EquipmentState::InService);
        self::assertSame([$trailer, $sailLoft], $equipment->storageLocations());
        self::assertSame(['M2', 'M3'], array_map(static fn (EquipmentUnit $unit): string => $unit->label, $equipment->unitsStoredIn($sailLoft)));
        self::assertSame(['M1'], array_map(static fn (EquipmentUnit $unit): string => $unit->label, $equipment->unitsStoredIn($trailer)));
    }

    public function testItRefusesTheLocationOfAnotherAssociation(): void
    {
        $slugGenerator = self::createStub(SlugGenerator::class);
        $slugGenerator->method('generate')->willReturn(new Slug('club-de-tennis'));
        $location = new StorageLocation(Association::register('Club de tennis', $slugGenerator), 'Local');
        $equipment = $this->storedIn('Voilerie');
        $unit = $equipment->addUnit('M1', EquipmentState::InService);
        $details = new EquipmentDetails('Gilets', new \DateTimeImmutable('2024-03-15'), storageLocation: $location);

        $refused = 0;
        foreach ([
            fn () => Equipment::pooled($this->category(ProcessingMode::Pooled), $details),
            static fn () => $equipment->describe($details),
            static fn () => $equipment->addUnit('M2', EquipmentState::InService, storageLocation: $location),
            static fn () => $equipment->placeUnit($unit->id, $location, null),
        ] as $operation) {
            try {
                $operation();
            } catch (EquipmentException $e) {
                self::assertSame(EquipmentException::storageLocationOfAnotherAssociation($location->id)->getMessage(), $e->getMessage());
                ++$refused;
            }
        }
        self::assertSame(4, $refused);
        self::assertSame(['M1'], array_map(static fn (EquipmentUnit $unit): string => $unit->label, $equipment->units()));
    }

    private function storedIn(string $location, ?string $detail = null): Equipment
    {
        return Equipment::pooled(
            $this->category(ProcessingMode::Pooled),
            new EquipmentDetails('Gilets', new \DateTimeImmutable('2024-03-15'), storageLocation: new StorageLocation($this->association, $location), locationDetail: $detail),
        );
    }

    /**
     * Two text attributes ("Marque", "Taille de voile" for a pooled category) and a number.
     *
     * @return array{Category, AttributeDefinition, AttributeDefinition}
     */
    private function motorBoats(ProcessingMode $processingMode): array
    {
        $category = $this->category($processingMode);
        $text = AttributeDefinition::create(ProcessingMode::Pooled === $processingMode ? 'Taille de voile' : 'Marque', AttributeType::Text);
        $power = AttributeDefinition::create('Puissance', AttributeType::Number);
        $category->defineAttributes([$text, $power]);

        return [$category, $text, $power];
    }

    private function category(ProcessingMode $processingMode): Category
    {
        return new Category($this->association, 'Catégorie', $processingMode);
    }

    private static function details(): EquipmentDetails
    {
        return new EquipmentDetails('Plots', new \DateTimeImmutable('2024-03-15'), new ManufacturingYear('2022'), 'Orange', locationDetail: 'Rack 01', internalReference: 'PLT-01', priceAtArrival: 1990);
    }

    private static function priced(string $inventoryEntryDate, ?int $priceAtArrival, ?string $yearlyDecrease = null): EquipmentDetails
    {
        return new EquipmentDetails(
            'Lasers',
            new \DateTimeImmutable($inventoryEntryDate),
            priceAtArrival: $priceAtArrival,
            yearlyDecrease: null === $yearlyDecrease ? null : new YearlyDecrease($yearlyDecrease),
        );
    }
}
