<?php
declare(strict_types=1);

namespace App\Tests\Unit\Domain\Model;

use App\Domain\Event\DomainEvent;
use App\Domain\Event\RecordsEvents;
use App\Domain\Exception\EquipmentException;
use App\Domain\Model\Association;
use App\Domain\Model\Category;
use App\Domain\Model\Equipment;
use App\Domain\Model\EquipmentState;
use App\Domain\Model\EquipmentUnit;
use App\Domain\Model\ProcessingMode;
use App\Domain\Service\SlugGenerator;
use App\Domain\ValueObject\EquipmentDetails;
use App\Domain\ValueObject\Id\EquipmentUnitId;
use App\Domain\ValueObject\ManufacturingYear;
use App\Domain\ValueObject\Slug;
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
        self::assertSame('Hangar', $equipment->location);
        self::assertSame('PLT-01', $equipment->internalReference);
        self::assertSame(1990, $equipment->purchaseValue);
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

    public function testItIsCreatedOnlyWithTheNamedConstructorOfTheModeOfItsCategory(): void
    {
        $this->expectException(EquipmentException::class);

        Equipment::individual($this->category(ProcessingMode::Pooled), self::details(), null, EquipmentState::InService);
    }

    #[TestWith([EquipmentState::OutOfService])]
    #[TestWith([EquipmentState::InMaintenance])]
    #[TestWith([EquipmentState::Decommissioned])]
    public function testItStartsOnlyInAnInitialState(EquipmentState $state): void
    {
        $this->expectExceptionObject(EquipmentException::invalidInitialState($state));

        Equipment::quantity($this->category(ProcessingMode::Quantity), self::details(), 1, $state);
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
        self::assertNull($equipment->location);
        self::assertNull($equipment->internalReference);
        self::assertNull($equipment->purchaseValue);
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

        $this->expectException(EquipmentException::class);

        $equipment->addUnit('M1', EquipmentState::OutOfService);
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

    private function category(ProcessingMode $processingMode): Category
    {
        return new Category($this->association, 'Catégorie', $processingMode);
    }

    private static function details(): EquipmentDetails
    {
        return new EquipmentDetails('Plots', new \DateTimeImmutable('2024-03-15'), new ManufacturingYear('2022'), 'Orange', 'Hangar', 'PLT-01', 1990);
    }

    public function testItRecordsItsCreationWithTheValuesOfTheCreation(): void
    {
        $category = $this->category(ProcessingMode::Quantity);
        $equipment = Equipment::quantity($category, self::details(), 24, EquipmentState::Planned);
        $equipment->changeQuantity(30);

        $events = $equipment->releaseEvents();

        self::assertSame($this->association, $events[0]->association());
        self::assertSame('equipment', $events[0]->targetType());
        self::assertSame(
            ['equipment.created', (string) $equipment->id, [
                'category_id' => (string) $category->id,
                'processing_mode' => 'quantity',
                'name' => 'Plots',
                'inventory_entry_date' => '2024-03-15',
                'manufacturing_year' => '2022',
                'notes' => 'Orange',
                'location' => 'Hangar',
                'internal_reference' => 'PLT-01',
                'purchase_value' => 1990,
                'quantity' => 24,
                'serial_number' => null,
                'state' => 'planned',
            ]],
            [$events[0]->action(), $events[0]->targetId(), $events[0]->changes()],
        );
        self::assertSame('equipment.quantity_changed', $events[1]->action());
    }

    public function testItRecordsEachChange(): void
    {
        $equipment = Equipment::individual($this->category(ProcessingMode::Individual), self::details(), null, EquipmentState::Planned);
        $equipment->releaseEvents();

        $equipment->describe(new EquipmentDetails('Minibus', new \DateTimeImmutable('2024-03-15')));
        $equipment->changeSerialNumber('AB-123-CD');
        $equipment->applyTransition($this->stateMachine, EquipmentState::COMMISSION);

        $id = (string) $equipment->id;
        self::assertSame(
            [
                ['equipment.described', $id, [
                    'name' => 'Minibus',
                    'inventory_entry_date' => '2024-03-15',
                    'manufacturing_year' => null,
                    'notes' => null,
                    'location' => null,
                    'internal_reference' => null,
                    'purchase_value' => null,
                ]],
                ['equipment.serial_number_changed', $id, ['serial_number' => 'AB-123-CD']],
                ['equipment.transition_applied', $id, ['transition' => 'commission']],
            ],
            self::released($equipment),
        );
    }

    public function testItRecordsNothingWhenAValueDoesNotChange(): void
    {
        $equipment = Equipment::quantity($this->category(ProcessingMode::Quantity), self::details(), 24, EquipmentState::Planned);
        $equipment->releaseEvents();

        $equipment->describe(self::details());
        $equipment->changeQuantity(24);

        self::assertSame([], $equipment->releaseEvents());
    }

    public function testARefusedTransitionRecordsNothing(): void
    {
        $equipment = Equipment::quantity($this->category(ProcessingMode::Quantity), self::details(), 24, EquipmentState::Planned);
        $equipment->releaseEvents();

        try {
            $equipment->applyTransition($this->stateMachine, EquipmentState::RETURN_TO_SERVICE);
        } catch (EquipmentException) {
        }

        self::assertSame([], $equipment->releaseEvents());
    }

    public function testItRecordsTheChangesOfItsUnitsOnTheUnits(): void
    {
        $equipment = Equipment::pooled($this->category(ProcessingMode::Pooled), self::details());
        $equipment->releaseEvents();

        $unit = $equipment->addUnit(' M1 ', EquipmentState::InService);
        $equipment->applyUnitTransition($this->stateMachine, $unit->id, EquipmentState::PUT_OUT_OF_SERVICE);
        $equipment->removeUnit($unit->id);

        $events = $equipment->releaseEvents();
        $equipmentId = (string) $equipment->id;
        self::assertSame(['equipment_unit'], array_values(array_unique(array_map(static fn (DomainEvent $event): string => $event->targetType(), $events))));
        self::assertSame($this->association, $events[0]->association());
        self::assertSame(
            [
                ['equipment_unit.added', (string) $unit->id, ['equipment_id' => $equipmentId, 'label' => 'M1', 'state' => 'in_service']],
                ['equipment_unit.transition_applied', (string) $unit->id, ['equipment_id' => $equipmentId, 'transition' => 'put_out_of_service']],
                ['equipment_unit.removed', (string) $unit->id, ['equipment_id' => $equipmentId, 'label' => 'M1']],
            ],
            array_map(static fn (DomainEvent $event): array => [$event->action(), $event->targetId(), $event->changes()], $events),
        );
    }

    /**
     * @return list<array{string, string, array<string, mixed>}> action, target id and changes of each released event
     */
    private static function released(RecordsEvents $aggregate): array
    {
        return array_map(
            static fn (DomainEvent $event): array => [$event->action(), $event->targetId(), $event->changes()],
            $aggregate->releaseEvents(),
        );
    }
}
