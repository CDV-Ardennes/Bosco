<?php
declare(strict_types=1);

namespace App\Tests\Unit\Domain\Model;

use App\Domain\Exception\InventoryException;
use App\Domain\Model\Association;
use App\Domain\Model\Category;
use App\Domain\Model\Equipment;
use App\Domain\Model\EquipmentState;
use App\Domain\Model\Inventory;
use App\Domain\Model\InventorySheet;
use App\Domain\Model\InventorySheetStatus;
use App\Domain\Model\InventoryStatus;
use App\Domain\Model\ProcessingMode;
use App\Domain\Model\User;
use App\Domain\Service\SlugGenerator;
use App\Domain\ValueObject\Email;
use App\Domain\ValueObject\EquipmentDetails;
use App\Domain\ValueObject\Id\InventorySheetId;
use App\Domain\ValueObject\Slug;
use Finite\StateMachine;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

#[CoversClass(Inventory::class)]
#[CoversClass(InventorySheet::class)]
final class InventoryTest extends TestCase
{
    use ClockSensitiveTrait;

    private Association $association;
    private User $user;

    protected function setUp(): void
    {
        $slugGenerator = self::createStub(SlugGenerator::class);
        $slugGenerator->method('generate')->willReturn(new Slug('club-de-voile'));
        $this->association = Association::register('Club de voile', $slugGenerator);
        $this->user = User::forAssociation($this->association, new Email('jane@example.com'), 'Jane', 'Doe');
    }

    public function testASessionStartsInProgressOnTheEquipment(): void
    {
        self::mockTime('2026-12-13 10:00:00');
        $equipment = $this->quantity();

        $inventory = Inventory::start($equipment, $this->user);

        self::assertSame($equipment, $inventory->equipment);
        self::assertSame($equipment->association, $inventory->association);
        self::assertSame(InventoryStatus::InProgress, $inventory->status);
        self::assertTrue($inventory->isInProgress());
        self::assertSame($this->user, $inventory->startedBy);
        self::assertEquals(new \DateTimeImmutable('2026-12-13 10:00:00'), $inventory->startedAt);
        self::assertNull($inventory->closedAt);
        self::assertSame([], $inventory->sheets());
    }

    #[TestWith([ProcessingMode::Quantity])]
    #[TestWith([ProcessingMode::Individual])]
    public function testADecommissionedEquipmentCannotBeInventoried(ProcessingMode $processingMode): void
    {
        $equipment = ProcessingMode::Quantity === $processingMode ? $this->quantity() : $this->individual();
        $equipment->applyTransition(new StateMachine(), EquipmentState::DECOMMISSION);

        self::assertFalse(Inventory::canStart($equipment));
        $this->expectException(InventoryException::class);

        Inventory::start($equipment, $this->user);
    }

    public function testAPooledEquipmentWithoutAUnitToInventoryCannotBeInventoried(): void
    {
        $equipment = $this->pooled('M1');
        $equipment->applyUnitTransition(new StateMachine(), $equipment->units()[0]->id, EquipmentState::DECOMMISSION);

        self::assertFalse(Inventory::canStart($equipment));
        self::assertFalse(Inventory::canStart($this->pooled()));
        $this->expectException(InventoryException::class);

        Inventory::start($equipment, $this->user);
    }

    public function testTheRemainingUnitsLeaveOutTheDecommissionedUnitsAndTheUnitsWithASheet(): void
    {
        $equipment = $this->pooled('M2', 'L1', 'M1', 'XL1');
        [$l1, $m1] = $equipment->units();
        $equipment->applyUnitTransition(new StateMachine(), $l1->id, EquipmentState::DECOMMISSION);
        $inventory = Inventory::start($equipment, null);

        $inventory->recordSheet($m1, null, EquipmentState::InService, null, $this->user);

        self::assertSame(['M2', 'XL1'], array_map(static fn ($unit): string => $unit->label, $inventory->remainingUnits()));
        self::assertSame([], Inventory::start($this->quantity(), null)->remainingUnits());
    }

    public function testASheetIsRecordedAsADraft(): void
    {
        self::mockTime('2026-12-13 10:00:00');
        $inventory = Inventory::start($this->quantity(), null);

        $sheet = $inventory->recordSheet(null, 22, null, '  Two lost at the regatta.  ', $this->user);

        self::assertSame([$sheet], $inventory->sheets());
        self::assertSame($inventory, $sheet->inventory);
        self::assertSame(InventorySheetStatus::Draft, $sheet->status);
        self::assertTrue($sheet->isDraft());
        self::assertTrue($inventory->hasDrafts());
        self::assertSame(22, $sheet->quantity);
        self::assertNull($sheet->state);
        self::assertSame('Two lost at the regatta.', $sheet->comment);
        self::assertSame($this->user, $sheet->actor);
        self::assertNull($sheet->validatedAt);
        self::assertEquals(new \DateTimeImmutable('2026-12-13 10:00:00'), $sheet->createdAt);
    }

    /**
     * @param list<mixed> $result unit label, quantity, state
     */
    #[TestWith([ProcessingMode::Quantity, [null, null, null]])]
    #[TestWith([ProcessingMode::Quantity, [null, 0, null]])]
    #[TestWith([ProcessingMode::Quantity, [null, 10, EquipmentState::InService]])]
    #[TestWith([ProcessingMode::Individual, [null, null, null]])]
    #[TestWith([ProcessingMode::Individual, [null, 1, EquipmentState::InService]])]
    #[TestWith([ProcessingMode::Pooled, [null, null, EquipmentState::InService]])]
    #[TestWith([ProcessingMode::Pooled, ['M1', null, null]])]
    #[TestWith([ProcessingMode::Pooled, ['M1', 1, EquipmentState::InService]])]
    public function testTheResultMustMatchTheProcessingMode(ProcessingMode $processingMode, array $result): void
    {
        $equipment = match ($processingMode) {
            ProcessingMode::Quantity => $this->quantity(),
            ProcessingMode::Pooled => $this->pooled('M1'),
            ProcessingMode::Individual => $this->individual(),
        };
        $inventory = Inventory::start($equipment, null);
        [$label, $quantity, $state] = $result;
        \assert(null === $quantity || \is_int($quantity));
        \assert(null === $state || $state instanceof EquipmentState);

        $this->expectException(InventoryException::class);

        $inventory->recordSheet(null === $label ? null : $equipment->units()[0], $quantity, $state, null, $this->user);
    }

    public function testAnItemHasOneSheetPerSession(): void
    {
        $individual = Inventory::start($this->individual(), null);
        $individual->recordSheet(null, null, EquipmentState::InService, null, $this->user);
        $pooled = Inventory::start($this->pooled('M1', 'M2'), null);
        [$m1, $m2] = $pooled->equipment->units();
        $pooled->recordSheet($m1, null, EquipmentState::InService, null, $this->user);
        $pooled->recordSheet($m2, null, EquipmentState::InService, null, $this->user);

        try {
            $individual->recordSheet(null, null, EquipmentState::InService, null, $this->user);
            self::fail('A second sheet of the equipment was recorded.');
        } catch (InventoryException) {
        }

        $this->expectException(InventoryException::class);

        $pooled->recordSheet($m1, null, EquipmentState::OutOfService, null, $this->user);
    }

    public function testAUnitSheetRecordsPresentOutOfServiceOrMissingOnly(): void
    {
        $equipment = $this->pooled('M1', 'M2', 'M3', 'M4');
        [$m1, $m2, $m3, $m4] = $equipment->units();
        $stateMachine = new StateMachine();
        $equipment->applyUnitTransition($stateMachine, $m2->id, EquipmentState::DECLARE_MISSING);
        $equipment->applyUnitTransition($stateMachine, $m3->id, EquipmentState::SEND_TO_MAINTENANCE);
        $equipment->applyUnitTransition($stateMachine, $m4->id, EquipmentState::PUT_OUT_OF_SERVICE);
        $inventory = Inventory::start($equipment, null);

        self::assertSame([EquipmentState::InService, EquipmentState::OutOfService, EquipmentState::Missing], Inventory::unitResults($m1));
        self::assertSame([EquipmentState::InService, EquipmentState::OutOfService, EquipmentState::Missing], Inventory::unitResults($m2));
        self::assertSame([EquipmentState::InMaintenance, EquipmentState::OutOfService, EquipmentState::Missing], Inventory::unitResults($m3));
        self::assertSame([EquipmentState::OutOfService, EquipmentState::Missing], Inventory::unitResults($m4));
        self::assertSame(EquipmentState::InService, Inventory::presentState($m2));

        $sheet = $inventory->recordSheet($m2, null, EquipmentState::Missing, null, $this->user);
        self::assertSame($m2, $sheet->unit);
        self::assertSame(EquipmentState::Missing, $sheet->state);

        $this->expectException(InventoryException::class);
        $this->expectExceptionMessage('A unit sheet cannot set the state "decommissioned".');

        $inventory->recordSheet($m1, null, EquipmentState::Decommissioned, null, $this->user);
    }

    public function testItFindsTheSheetOfAnItem(): void
    {
        $equipment = $this->pooled('M1', 'M2');
        [$m1, $m2] = $equipment->units();
        $pooled = Inventory::start($equipment, null);
        $sheet = $pooled->recordSheet($m1, null, EquipmentState::InService, null, $this->user);
        self::assertSame($sheet, $pooled->sheetOf($m1));
        self::assertNull($pooled->sheetOf($m2));

        $quantity = Inventory::start($this->quantity(), null);
        self::assertNull($quantity->sheetOf(null));
        $sheet = $quantity->recordSheet(null, 3, null, null, $this->user);
        self::assertSame($sheet, $quantity->sheetOf(null));
    }

    public function testADecommissionedUnitOrAUnitOfAnotherEquipmentIsNotInventoried(): void
    {
        $equipment = $this->pooled('M1', 'M2');
        [$m1] = $equipment->units();
        $equipment->applyUnitTransition(new StateMachine(), $m1->id, EquipmentState::DECOMMISSION);
        $inventory = Inventory::start($equipment, null);

        try {
            $inventory->recordSheet($m1, null, EquipmentState::Decommissioned, null, $this->user);
            self::fail('A decommissioned unit was inventoried.');
        } catch (InventoryException) {
        }

        $this->expectException(InventoryException::class);
        $this->expectExceptionMessage('This unit is not part of the inventory.');

        $inventory->recordSheet($this->pooled('M1')->units()[0], null, EquipmentState::InService, null, $this->user);
    }

    public function testADraftChangesAndIsValidated(): void
    {
        $clock = self::mockTime('2026-12-13 10:00:00');
        $other = User::forAssociation($this->association, new Email('john@example.com'), 'John', 'Doe');
        $inventory = Inventory::start($this->quantity(), null);
        $sheet = $inventory->recordSheet(null, 22, null, null, $this->user);
        $clock->sleep(60);

        $inventory->updateDraft($sheet->id, 23, null, 'Recounted.', $other);
        self::assertSame(23, $sheet->quantity);
        self::assertSame('Recounted.', $sheet->comment);
        self::assertSame($other, $sheet->actor);

        $clock->sleep(60);
        self::assertSame($sheet, $inventory->validateSheet($sheet->id, $this->user));

        self::assertSame(InventorySheetStatus::Validated, $sheet->status);
        self::assertSame($this->user, $sheet->actor);
        self::assertEquals(new \DateTimeImmutable('2026-12-13 10:02:00'), $sheet->validatedAt);
        self::assertEquals(new \DateTimeImmutable('2026-12-13 10:02:00'), $inventory->updatedAt);
        self::assertFalse($inventory->hasDrafts());
    }

    public function testAValidatedSheetIsFinal(): void
    {
        $inventory = Inventory::start($this->quantity(), null);
        $sheet = $inventory->recordSheet(null, 22, null, null, $this->user);
        $inventory->validateSheet($sheet->id, $this->user);

        foreach ([
            fn () => $inventory->updateDraft($sheet->id, 21, null, null, $this->user),
            fn () => $inventory->validateSheet($sheet->id, $this->user),
            fn () => $inventory->attachPhoto($sheet->id, 'photo.jpg'),
            fn () => $inventory->removeDraft($sheet->id),
        ] as $operation) {
            try {
                $operation();
                self::fail('A validated sheet changed.');
            } catch (InventoryException $e) {
                self::assertSame('A validated sheet cannot change.', $e->getMessage());
            }
        }
    }

    public function testAPhotoIsAttachedToADraftAndReplacesThePreviousOne(): void
    {
        $equipment = $this->pooled('M1');
        $inventory = Inventory::start($equipment, null);
        $unit = $equipment->units()[0];
        $sheet = $inventory->recordSheet($unit, null, EquipmentState::InService, null, $this->user);

        $path = $sheet->photoPathFor('JPG');
        self::assertSame(\sprintf('%s/%s/%s/%s.jpg', $this->association->id, $equipment->id, $unit->id, $sheet->id), $path);
        self::assertNull($inventory->attachPhoto($sheet->id, $path));
        self::assertSame($path, $inventory->attachPhoto($sheet->id, 'other.png'));
        self::assertSame('other.png', $sheet->photoPath);

        $individual = Inventory::start($this->individual(), null);
        $individualSheet = $individual->recordSheet(null, null, EquipmentState::InService, null, $this->user);
        self::assertSame(\sprintf('%s/%s/%s.png', $this->association->id, $individual->equipment->id, $individualSheet->id), $individualSheet->photoPathFor('png'));
    }

    public function testADraftIsRemoved(): void
    {
        $inventory = Inventory::start($this->quantity(), null);
        $sheet = $inventory->recordSheet(null, 22, null, null, $this->user);

        self::assertSame($sheet, $inventory->removeDraft($sheet->id));
        self::assertSame([], $inventory->sheets());

        $this->expectException(InventoryException::class);

        $inventory->sheet(InventorySheetId::create());
    }

    public function testTheSessionIsClosedWhenNoSheetIsADraft(): void
    {
        $clock = self::mockTime('2026-12-13 10:00:00');
        $inventory = Inventory::start($this->quantity(), null);
        $sheet = $inventory->recordSheet(null, 22, null, null, $this->user);

        try {
            $inventory->close($this->user);
            self::fail('A session with a draft was closed.');
        } catch (InventoryException $e) {
            self::assertSame('The inventory cannot be closed while a sheet is a draft.', $e->getMessage());
        }

        $inventory->validateSheet($sheet->id, $this->user);
        $clock->sleep(60);
        $inventory->close($this->user);

        self::assertSame(InventoryStatus::Closed, $inventory->status);
        self::assertFalse($inventory->isInProgress());
        self::assertSame($this->user, $inventory->closedBy);
        self::assertEquals(new \DateTimeImmutable('2026-12-13 10:01:00'), $inventory->closedAt);
    }

    public function testAClosedSessionDoesNotChange(): void
    {
        $inventory = Inventory::start($this->quantity(), null);
        $inventory->close(null);

        try {
            $inventory->close(null);
            self::fail('A closed session was closed again.');
        } catch (InventoryException $e) {
            self::assertSame('The inventory is closed.', $e->getMessage());
        }

        $this->expectException(InventoryException::class);

        $inventory->recordSheet(null, 22, null, null, $this->user);
    }

    private function category(ProcessingMode $processingMode): Category
    {
        return new Category($this->association, 'Catégorie', $processingMode);
    }

    private function quantity(): Equipment
    {
        return Equipment::quantity($this->category(ProcessingMode::Quantity), self::details(), 24, EquipmentState::InService);
    }

    private function individual(): Equipment
    {
        return Equipment::individual($this->category(ProcessingMode::Individual), self::details(), null, EquipmentState::InService);
    }

    private function pooled(string ...$labels): Equipment
    {
        $equipment = Equipment::pooled($this->category(ProcessingMode::Pooled), self::details());
        foreach ($labels as $label) {
            $equipment->addUnit($label, EquipmentState::InService);
        }

        return $equipment;
    }

    private static function details(): EquipmentDetails
    {
        return new EquipmentDetails('Plots', new \DateTimeImmutable('2024-03-15'));
    }
}
