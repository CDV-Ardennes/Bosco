<?php
declare(strict_types=1);

namespace App\Domain\Model;

use App\Domain\Event\EquipmentCreated;
use App\Domain\Event\EquipmentDescribed;
use App\Domain\Event\EquipmentQuantityChanged;
use App\Domain\Event\EquipmentSerialNumberChanged;
use App\Domain\Event\EquipmentTransitionApplied;
use App\Domain\Event\EquipmentUnitAdded;
use App\Domain\Event\EquipmentUnitRemoved;
use App\Domain\Event\EquipmentUnitTransitionApplied;
use App\Domain\Event\EventRecorder;
use App\Domain\Event\RecordsEvents;
use App\Domain\Exception\EquipmentException;
use App\Domain\ValueObject\EquipmentDetails;
use App\Domain\ValueObject\Id\EquipmentId;
use App\Domain\ValueObject\Id\EquipmentUnitId;
use App\Domain\ValueObject\ManufacturingYear;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping\Column;
use Doctrine\ORM\Mapping\Entity;
use Doctrine\ORM\Mapping\Id;
use Doctrine\ORM\Mapping\JoinColumn;
use Doctrine\ORM\Mapping\ManyToOne;
use Doctrine\ORM\Mapping\OneToMany;
use Doctrine\ORM\Mapping\Table;
use Finite\Exception\TransitionNotReachableException;
use Finite\StateMachine;
use Symfony\Component\Clock\Clock;

/**
 * A piece of equipment of an association. The processing mode of its category says how it is tracked (ADR 0012):
 *
 * - Quantity: a number of units that are not identified, with one lifecycle state;
 * - Pooled: identified units (EquipmentUnit), each with its own lifecycle state, and no state on the equipment;
 * - Individual: one item, with an optional serial number or registration, and one lifecycle state.
 *
 * The category doesn't change after the creation.
 */
#[Entity]
#[Table(name: 'equipment')]
class Equipment implements RecordsEvents
{
    use EventRecorder;

    public const int SERIAL_NUMBER_MAX_LENGTH = 100;

    #[Id]
    #[Column(type: 'equipment_id')]
    public private(set) EquipmentId $id;

    #[ManyToOne(targetEntity: Association::class)]
    #[JoinColumn(name: 'association_id', nullable: false, onDelete: 'CASCADE')]
    public private(set) Association $association;

    #[ManyToOne(targetEntity: Category::class)]
    #[JoinColumn(name: 'category_id', nullable: false, onDelete: 'CASCADE')]
    public private(set) Category $category;

    #[Column(length: EquipmentDetails::NAME_MAX_LENGTH)]
    public private(set) string $name;

    #[Column(type: 'date_immutable')]
    public private(set) \DateTimeImmutable $inventoryEntryDate;

    #[Column(type: 'manufacturing_year', length: 4, nullable: true)]
    public private(set) ?ManufacturingYear $manufacturingYear;

    #[Column(type: 'text', nullable: true)]
    public private(set) ?string $notes;

    #[Column(length: EquipmentDetails::LOCATION_MAX_LENGTH, nullable: true)]
    public private(set) ?string $location;

    #[Column(length: EquipmentDetails::INTERNAL_REFERENCE_MAX_LENGTH, nullable: true)]
    public private(set) ?string $internalReference;

    /** In euro cents. */
    #[Column(nullable: true)]
    public private(set) ?int $purchaseValue;

    /** Null for a pooled equipment: its units have the states. */
    #[Column(length: 16, nullable: true, enumType: EquipmentState::class)]
    public private(set) ?EquipmentState $state = null;

    /** Set for the Quantity mode only. */
    #[Column(nullable: true)]
    public private(set) ?int $quantity = null;

    /** Can be set for the Individual mode only. */
    #[Column(length: self::SERIAL_NUMBER_MAX_LENGTH, nullable: true)]
    public private(set) ?string $serialNumber = null;

    /** @var Collection<int, EquipmentUnit> */
    #[OneToMany(targetEntity: EquipmentUnit::class, mappedBy: 'equipment', cascade: ['persist'], orphanRemoval: true)]
    private Collection $units;

    #[Column(type: 'datetime_immutable')]
    public private(set) \DateTimeImmutable $createdAt;

    #[Column(type: 'datetime_immutable')]
    public private(set) \DateTimeImmutable $updatedAt;

    private function __construct(Category $category, ProcessingMode $processingMode, EquipmentDetails $details)
    {
        if ($category->processingMode !== $processingMode) {
            throw EquipmentException::categoryModeMismatch($processingMode, $category->processingMode);
        }

        $this->id = EquipmentId::create();
        $this->association = $category->association;
        $this->category = $category;
        $this->units = new ArrayCollection();
        $this->applyDetails($details);
        $this->createdAt = $this->updatedAt = Clock::get()->now();
    }

    public static function quantity(Category $category, EquipmentDetails $details, int $quantity, EquipmentState $state): self
    {
        $equipment = new self($category, ProcessingMode::Quantity, $details);
        $equipment->quantity = self::validQuantity($quantity);
        $equipment->state = self::validInitialState($state);
        $equipment->record(new EquipmentCreated($equipment));

        return $equipment;
    }

    public static function pooled(Category $category, EquipmentDetails $details): self
    {
        $equipment = new self($category, ProcessingMode::Pooled, $details);
        $equipment->record(new EquipmentCreated($equipment));

        return $equipment;
    }

    public static function individual(Category $category, EquipmentDetails $details, ?string $serialNumber, EquipmentState $state): self
    {
        $equipment = new self($category, ProcessingMode::Individual, $details);
        $equipment->serialNumber = self::validSerialNumber($serialNumber);
        $equipment->state = self::validInitialState($state);
        $equipment->record(new EquipmentCreated($equipment));

        return $equipment;
    }

    public function describe(EquipmentDetails $details): void
    {
        if (!$this->hasDetails($details)) {
            $this->record(new EquipmentDescribed($this, $details));
        }
        $this->applyDetails($details);
        $this->touch();
    }

    public function changeQuantity(int $quantity): void
    {
        $this->assertMode(ProcessingMode::Quantity, 'change the quantity');
        $quantity = self::validQuantity($quantity);
        if ($quantity !== $this->quantity) {
            $this->record(new EquipmentQuantityChanged($this, $quantity));
        }
        $this->quantity = $quantity;
        $this->touch();
    }

    /**
     * @param string|null $serialNumber null or an empty string removes the serial number
     */
    public function changeSerialNumber(?string $serialNumber): void
    {
        $this->assertMode(ProcessingMode::Individual, 'change the serial number');
        $serialNumber = self::validSerialNumber($serialNumber);
        if ($serialNumber !== $this->serialNumber) {
            $this->record(new EquipmentSerialNumberChanged($this, $serialNumber));
        }
        $this->serialNumber = $serialNumber;
        $this->touch();
    }

    /**
     * Applies a transition of EquipmentState to a quantity or individual equipment.
     *
     * @throws EquipmentException when the transition is unknown or not allowed from the current state
     */
    public function applyTransition(StateMachine $stateMachine, string $transition): void
    {
        if (ProcessingMode::Pooled === $this->category->processingMode) {
            throw EquipmentException::wrongProcessingMode($this->category->processingMode, 'a state on the equipment');
        }

        try {
            $stateMachine->apply($this, $transition);
        } catch (TransitionNotReachableException) {
            throw EquipmentException::transitionNotAllowed($transition, $this->state);
        }

        $this->record(new EquipmentTransitionApplied($this, $transition));
        $this->touch();
    }

    /**
     * @return list<EquipmentUnit> sorted by label
     */
    public function units(): array
    {
        $units = $this->units->toArray();
        usort($units, static fn (EquipmentUnit $a, EquipmentUnit $b): int => strnatcasecmp($a->label, $b->label));

        return $units;
    }

    /**
     * Compares the trimmed labels without regard to case.
     */
    public function hasUnitLabel(string $label): bool
    {
        $label = mb_strtolower(trim($label));

        return $this->units->exists(static fn (int $key, EquipmentUnit $unit): bool => mb_strtolower($unit->label) === $label);
    }

    public function addUnit(string $label, EquipmentState $state): EquipmentUnit
    {
        $this->assertMode(ProcessingMode::Pooled, 'identified units');
        if ($this->hasUnitLabel($label)) {
            throw EquipmentException::duplicateUnitLabel();
        }

        $unit = new EquipmentUnit($this, $label, $state);
        $this->units->add($unit);
        $this->record(new EquipmentUnitAdded($unit));
        $this->touch();

        return $unit;
    }

    public function removeUnit(EquipmentUnitId $unitId): void
    {
        $unit = $this->unit($unitId);
        $this->units->removeElement($unit);
        $this->record(new EquipmentUnitRemoved($unit));
        $this->touch();
    }

    /**
     * @throws EquipmentException when the unit is not found, or the transition is unknown or not allowed
     */
    public function applyUnitTransition(StateMachine $stateMachine, EquipmentUnitId $unitId, string $transition): void
    {
        $unit = $this->unit($unitId);
        $unit->applyTransition($stateMachine, $transition);
        $this->record(new EquipmentUnitTransitionApplied($unit, $transition));
        $this->touch();
    }

    /**
     * @throws EquipmentException when the unit doesn't belong to this equipment
     */
    public function unit(EquipmentUnitId $unitId): EquipmentUnit
    {
        $this->assertMode(ProcessingMode::Pooled, 'identified units');

        return $this->units->findFirst(static fn (int $key, EquipmentUnit $unit): bool => $unit->id->value->equals($unitId->value))
            ?? throw EquipmentException::unitNotFound($this->id, $unitId);
    }

    private function applyDetails(EquipmentDetails $details): void
    {
        $this->name = $details->name;
        $this->inventoryEntryDate = $details->inventoryEntryDate;
        $this->manufacturingYear = $details->manufacturingYear;
        $this->notes = $details->notes;
        $this->location = $details->location;
        $this->internalReference = $details->internalReference;
        $this->purchaseValue = $details->purchaseValue;
    }

    private function hasDetails(EquipmentDetails $details): bool
    {
        return $details->name === $this->name
            && $details->inventoryEntryDate->format('Y-m-d') === $this->inventoryEntryDate->format('Y-m-d')
            && $details->manufacturingYear?->value === $this->manufacturingYear?->value
            && $details->notes === $this->notes
            && $details->location === $this->location
            && $details->internalReference === $this->internalReference
            && $details->purchaseValue === $this->purchaseValue;
    }

    private function assertMode(ProcessingMode $expected, string $operation): void
    {
        if ($this->category->processingMode !== $expected) {
            throw EquipmentException::wrongProcessingMode($this->category->processingMode, $operation);
        }
    }

    private function touch(): void
    {
        $this->updatedAt = Clock::get()->now();
    }

    private static function validQuantity(int $quantity): int
    {
        if ($quantity < 1) {
            throw EquipmentException::invalidQuantity();
        }

        return $quantity;
    }

    private static function validInitialState(EquipmentState $state): EquipmentState
    {
        if (!$state->isInitial()) {
            throw EquipmentException::invalidInitialState($state);
        }

        return $state;
    }

    private static function validSerialNumber(?string $serialNumber): ?string
    {
        $serialNumber = trim($serialNumber ?? '');
        if ('' === $serialNumber) {
            return null;
        }
        if (mb_strlen($serialNumber) > self::SERIAL_NUMBER_MAX_LENGTH) {
            throw EquipmentException::textTooLong('serial number', self::SERIAL_NUMBER_MAX_LENGTH);
        }

        return $serialNumber;
    }
}
