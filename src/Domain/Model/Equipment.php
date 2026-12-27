<?php
declare(strict_types=1);

namespace App\Domain\Model;

use App\Domain\Exception\EquipmentException;
use App\Domain\Exception\ValueObjectException;
use App\Domain\ValueObject\AttributeChange;
use App\Domain\ValueObject\AttributeValues;
use App\Domain\ValueObject\EquipmentDetails;
use App\Domain\ValueObject\Id\EquipmentId;
use App\Domain\ValueObject\Id\EquipmentUnitId;
use App\Domain\ValueObject\ManufacturingYear;
use App\Domain\ValueObject\ShortCode;
use App\Domain\ValueObject\YearlyDecrease;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping\Column;
use Doctrine\ORM\Mapping\Entity;
use Doctrine\ORM\Mapping\Id;
use Doctrine\ORM\Mapping\JoinColumn;
use Doctrine\ORM\Mapping\ManyToOne;
use Doctrine\ORM\Mapping\OneToMany;
use Doctrine\ORM\Mapping\Table;
use Doctrine\ORM\Mapping\UniqueConstraint;
use Finite\Exception\TransitionNotReachableException;
use Finite\StateMachine;
use Finite\Transition\TransitionInterface;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Uid\Uuid;

/**
 * A piece of equipment of an association. The processing mode of its category says how it is tracked (ADR 0012):
 *
 * - Quantity: a number of units that are not identified, with one lifecycle state;
 * - Pooled: identified units (EquipmentUnit), each with its own lifecycle state, and no state on the equipment;
 * - Individual: one item, with an optional serial number or registration, and one lifecycle state.
 *
 * The category doesn't change after the creation.
 *
 * The equipment holds the values of the custom attributes of its category, and each unit of a pooled equipment can
 * replace them (ADR 0027).
 */
#[Entity]
#[Table(name: 'equipment')]
#[UniqueConstraint(name: 'equipment_short_code', columns: ['short_code'])]
class Equipment
{
    use Timestamps;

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

    /** Unique across all associations, because the short URL of the QR code has no slug (ADR 0029). It never changes. */
    #[Column(type: 'short_code', length: ShortCode::LENGTH, options: ['fixed' => true])]
    public private(set) ShortCode $shortCode;

    #[Column(length: EquipmentDetails::NAME_MAX_LENGTH)]
    public private(set) string $name;

    #[Column(type: 'date_immutable')]
    public private(set) \DateTimeImmutable $inventoryEntryDate;

    #[Column(type: 'manufacturing_year', length: 4, nullable: true)]
    public private(set) ?ManufacturingYear $manufacturingYear;

    #[Column(type: 'text', nullable: true)]
    public private(set) ?string $notes;

    /** Where the whole equipment is stored, and the units that have no location of their own. */
    #[ManyToOne(targetEntity: StorageLocation::class)]
    #[JoinColumn(name: 'storage_location_id', nullable: true)]
    public private(set) ?StorageLocation $storageLocation;

    /** Where the equipment is in its location, such as « Rack 01 ». */
    #[Column(length: EquipmentDetails::LOCATION_DETAIL_MAX_LENGTH, nullable: true)]
    public private(set) ?string $locationDetail;

    #[Column(length: EquipmentDetails::INTERNAL_REFERENCE_MAX_LENGTH, nullable: true)]
    public private(set) ?string $internalReference;

    /** The value of one item when it entered the inventory, in euro cents. */
    #[Column(nullable: true)]
    public private(set) ?int $priceAtArrival;

    #[Column(type: 'yearly_decrease', precision: 5, scale: 2, nullable: true)]
    public private(set) ?YearlyDecrease $yearlyDecrease;

    /** What one item would cost today, in euro cents. An indication only: the current value doesn't use it. */
    #[Column(nullable: true)]
    public private(set) ?int $estimatedReplacementPrice;

    /** Null for a pooled equipment: its units have the states. */
    #[Column(length: 16, nullable: true, enumType: EquipmentState::class)]
    public private(set) ?EquipmentState $state = null;

    /** Why the equipment is out of service or in maintenance. Null in the other states, and for a pooled equipment (ADR 0012). */
    #[Column(type: 'text', nullable: true)]
    public private(set) ?string $statusComment = null;

    /** Set for the Quantity mode only. */
    #[Column(nullable: true)]
    public private(set) ?int $quantity = null;

    /** Can be set for the Individual mode only. */
    #[Column(length: self::SERIAL_NUMBER_MAX_LENGTH, nullable: true)]
    public private(set) ?string $serialNumber = null;

    /** The values of the custom attributes of the category, by attribute id (ADR 0027). */
    #[Column(type: 'attribute_values', options: ['jsonb' => true])]
    public private(set) AttributeValues $attributeValues;

    /** The path of the usage guide, a PDF, in the DocumentStorage (ADR 0037). */
    #[Column(length: 255, nullable: true)]
    public private(set) ?string $usageGuidePath = null;

    /** @var Collection<int, EquipmentUnit> */
    #[OneToMany(targetEntity: EquipmentUnit::class, mappedBy: 'equipment', cascade: ['persist'], orphanRemoval: true)]
    private Collection $units;

    private function __construct(Category $category, ProcessingMode $processingMode, EquipmentDetails $details)
    {
        if ($category->processingMode !== $processingMode) {
            throw EquipmentException::categoryModeMismatch($processingMode, $category->processingMode);
        }

        $this->id = EquipmentId::create();
        $this->association = $category->association;
        $this->category = $category;
        $this->shortCode = ShortCode::generate();
        $this->units = new ArrayCollection();
        $this->attributeValues = new AttributeValues();
        $this->applyDetails($details);
        $this->createdAt = $this->updatedAt = Clock::get()->now();
    }

    /**
     * Replaces the generated short code, when another equipment already has it. The equipment must not be saved yet.
     *
     * @internal use EquipmentRepository::save()
     */
    public function drawNewShortCode(): void
    {
        $this->shortCode = ShortCode::generate();
    }

    /**
     * @param string|null $statusComment for an equipment that starts out of service only
     */
    public static function quantity(Category $category, EquipmentDetails $details, int $quantity, EquipmentState $state, ?string $statusComment = null): self
    {
        $equipment = new self($category, ProcessingMode::Quantity, $details);
        $equipment->quantity = self::validQuantity($quantity);
        $equipment->startIn($state, $statusComment);

        return $equipment;
    }

    public static function pooled(Category $category, EquipmentDetails $details): self
    {
        return new self($category, ProcessingMode::Pooled, $details);
    }

    /**
     * @param string|null $statusComment for an equipment that starts out of service only
     */
    public static function individual(Category $category, EquipmentDetails $details, ?string $serialNumber, EquipmentState $state, ?string $statusComment = null): self
    {
        $equipment = new self($category, ProcessingMode::Individual, $details);
        $equipment->serialNumber = self::validSerialNumber($serialNumber);
        $equipment->startIn($state, $statusComment);

        return $equipment;
    }

    public function describe(EquipmentDetails $details): void
    {
        $this->applyDetails($details);
        $this->touch();
    }

    public function changeQuantity(int $quantity): void
    {
        $this->assertMode(ProcessingMode::Quantity, 'change the quantity');
        $this->quantity = self::validQuantity($quantity);
        $this->touch();
    }

    /**
     * @param string|null $serialNumber null or an empty string removes the serial number
     */
    public function changeSerialNumber(?string $serialNumber): void
    {
        $this->assertMode(ProcessingMode::Individual, 'change the serial number');
        $this->serialNumber = self::validSerialNumber($serialNumber);
        $this->touch();
    }

    /**
     * Sets the values of attributes of the category. The other attributes keep their values.
     *
     * @param array<string, mixed> $values by attribute id; null or an empty text removes the value
     *
     * @throws EquipmentException   when an id is not an attribute of the category
     * @throws ValueObjectException when a value doesn't match the type of its attribute
     */
    public function changeAttributeValues(array $values): void
    {
        $attributeValues = $this->validAttributeValues($this->attributeValues, $values);
        if (!$attributeValues->equals($this->attributeValues)) {
            $this->attributeValues = $attributeValues;
            $this->touch();
        }
    }

    /**
     * Sets the values of attributes of a unit, which replace the values of the equipment for this unit.
     *
     * @param array<string, mixed> $values by attribute id; null or an empty text removes the value of the unit
     *
     * @throws EquipmentException   when the unit is not found, or an id is not an attribute of the category
     * @throws ValueObjectException when a value doesn't match the type of its attribute
     */
    public function changeUnitAttributeValues(EquipmentUnitId $unitId, array $values): void
    {
        $unit = $this->unit($unitId);
        $attributeValues = $this->validAttributeValues($unit->attributeValues, $values);
        if (!$attributeValues->equals($unit->attributeValues)) {
            $unit->replaceAttributeValues($attributeValues);
            $this->touch();
        }
    }

    /**
     * Removes and converts the values of the equipment and of its units after a change of the attributes of the
     * category. The caller has applied the change to the category first.
     *
     * @return int the number of values dropped
     */
    public function applyAttributeChange(AttributeChange $change): int
    {
        if ($change->isEmpty()) {
            return 0;
        }

        [$attributeValues, $dropped] = $this->attributeValues->applying($change);
        if (!$attributeValues->equals($this->attributeValues)) {
            $this->attributeValues = $attributeValues;
            $this->touch();
        }
        foreach ($this->units as $unit) {
            [$unitValues, $unitDropped] = $unit->attributeValues->applying($change);
            $unit->replaceAttributeValues($unitValues);
            $dropped += $unitDropped;
        }

        return $dropped;
    }

    /**
     * How many values of the equipment and of its units a change of the attributes of the category would drop.
     */
    public function countDroppedBy(AttributeChange $change): int
    {
        if ($change->isEmpty()) {
            return 0;
        }

        $dropped = $this->attributeValues->applying($change)[1];
        foreach ($this->units as $unit) {
            $dropped += $unit->attributeValues->applying($change)[1];
        }

        return $dropped;
    }

    /**
     * The directory of the usage guide in the DocumentStorage.
     */
    public function usageGuideDirectory(): string
    {
        return $this->association->id.'/'.$this->id;
    }

    /**
     * Where a new usage guide goes. Each guide has its own path, so that a text extracted from a replaced guide is never
     * taken for the text of the current one (ADR 0037).
     */
    public function newUsageGuidePath(): string
    {
        return $this->usageGuideDirectory().'/'.Uuid::v7().'.pdf';
    }

    /**
     * Attaches the usage guide, or replaces it.
     *
     * @return string|null the path of the replaced guide, whose file the caller deletes
     */
    public function attachUsageGuide(string $path): ?string
    {
        $replaced = $this->usageGuidePath;
        $this->usageGuidePath = $path;
        $this->touch();

        return $replaced;
    }

    /**
     * @return string|null the path of the removed guide, whose file the caller deletes
     */
    public function removeUsageGuide(): ?string
    {
        $removed = $this->usageGuidePath;
        if (null !== $removed) {
            $this->usageGuidePath = null;
            $this->touch();
        }

        return $removed;
    }

    /**
     * Applies a transition of EquipmentState to a quantity or individual equipment. The status comment replaces the
     * previous one; only the transitions to a state that accepts it take one (ADR 0012).
     *
     * @throws EquipmentException when the transition is unknown or not allowed from the current state, or takes no
     *                            status comment
     */
    public function applyTransition(StateMachine $stateMachine, string $transition, ?string $statusComment = null): void
    {
        if (ProcessingMode::Pooled === $this->category->processingMode) {
            throw EquipmentException::wrongProcessingMode($this->category->processingMode, 'a state on the equipment');
        }
        $statusComment = EquipmentState::validStatusComment($statusComment);
        if (null !== $statusComment && !EquipmentState::transitionAcceptsStatusComment($transition)) {
            throw EquipmentException::statusCommentNotAllowed($transition);
        }

        try {
            $stateMachine->apply($this, $transition);
        } catch (TransitionNotReachableException) {
            throw EquipmentException::transitionNotAllowed($transition, $this->state);
        }

        $this->statusComment = $statusComment;
        $this->touch();
    }

    /**
     * Brings a quantity or individual equipment to the target state with the transition that leads to it, for an
     * inventory sheet. When the target accepts a status comment, a comment replaces the previous one, even when the
     * state doesn't change. Otherwise the comment is ignored (ADR 0014).
     *
     * @throws EquipmentException when no transition leads from the current state to the target
     */
    public function changeStateTo(StateMachine $stateMachine, EquipmentState $target, ?string $statusComment = null): void
    {
        if (ProcessingMode::Pooled === $this->category->processingMode) {
            throw EquipmentException::wrongProcessingMode($this->category->processingMode, 'a state on the equipment');
        }
        $statusComment = $target->acceptsStatusComment() ? EquipmentState::validStatusComment($statusComment) : null;
        if ($target === $this->state) {
            if (null !== $statusComment) {
                $this->statusComment = $statusComment;
                $this->touch();
            }

            return;
        }

        $this->applyTransition($stateMachine, self::transitionTo($stateMachine, $this, $this->state, $target), $statusComment);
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
     * The units that are not decommissioned: the ones to inventory, to report, to print and to show on the public page.
     *
     * @return list<EquipmentUnit> sorted by label
     */
    public function activeUnits(): array
    {
        return array_values(array_filter($this->units(), static fn (EquipmentUnit $unit): bool => EquipmentState::Decommissioned !== $unit->state));
    }

    public function hasUnit(EquipmentUnit $unit): bool
    {
        return $unit->equipment->id->equals($this->id);
    }

    /**
     * Compares the trimmed labels without regard to case.
     */
    public function hasUnitLabel(string $label): bool
    {
        $label = mb_strtolower(trim($label));

        return $this->units->exists(static fn (int $key, EquipmentUnit $unit): bool => mb_strtolower($unit->label) === $label);
    }

    /**
     * Finds a unit by its label, trimmed and without regard to case, like hasUnitLabel().
     *
     * @throws EquipmentException when no unit has this label
     */
    public function unitByLabel(string $label): EquipmentUnit
    {
        $this->assertMode(ProcessingMode::Pooled, 'identified units');
        $normalized = mb_strtolower(trim($label));

        return $this->units->findFirst(static fn (int $key, EquipmentUnit $unit): bool => mb_strtolower($unit->label) === $normalized)
            ?? throw EquipmentException::unitLabelNotFound($this->id, trim($label));
    }

    /**
     * The current value of one item, from its price at arrival and the yearly decrease (ADR 0012). Null when the
     * equipment has no price at arrival.
     *
     * @return int|null in euro cents
     */
    public function currentValue(): ?int
    {
        return null === $this->priceAtArrival ? null : $this->valueOf($this->priceAtArrival);
    }

    /**
     * The current value of a price at arrival, with the yearly decrease and the inventory entry date of this equipment.
     * The units of a pooled equipment use it with their own price.
     *
     * @param int $priceAtArrival in euro cents
     *
     * @return int in euro cents
     */
    public function valueOf(int $priceAtArrival): int
    {
        return $this->yearlyDecrease?->valueAfter($priceAtArrival, $this->inventoryEntryDate, Clock::get()->now()) ?? $priceAtArrival;
    }

    /**
     * @param int|null             $priceAtArrival  in euro cents, null to take the price of the equipment
     * @param string|null          $statusComment   for a unit that starts out of service only
     * @param array<string, mixed> $attributeValues the values that replace the ones of the equipment, by attribute id
     * @param StorageLocation|null $storageLocation null to take the location of the equipment
     * @param string|null          $locationDetail  see EquipmentUnit::effectiveLocationDetail()
     */
    public function addUnit(
        string $label,
        EquipmentState $state,
        ?int $priceAtArrival = null,
        ?string $notes = null,
        ?string $statusComment = null,
        array $attributeValues = [],
        ?StorageLocation $storageLocation = null,
        ?string $locationDetail = null,
    ): EquipmentUnit {
        $this->assertMode(ProcessingMode::Pooled, 'identified units');
        if ($this->hasUnitLabel($label)) {
            throw EquipmentException::duplicateUnitLabel();
        }

        $unit = new EquipmentUnit($this, $label, $state, $priceAtArrival, $notes, $statusComment);
        $unit->replaceAttributeValues($this->validAttributeValues($unit->attributeValues, $attributeValues));
        $unit->place($this->validStorageLocation($storageLocation), $locationDetail);
        $this->units->add($unit);
        $this->touch();

        return $unit;
    }

    public function removeUnit(EquipmentUnitId $unitId): void
    {
        $this->units->removeElement($this->unit($unitId));
        $this->touch();
    }

    /**
     * Changes the price at arrival and the notes of a unit.
     *
     * @param int|null $priceAtArrival in euro cents, null to take the price of the equipment
     *
     * @throws EquipmentException when the unit is not found, or the price is negative
     */
    public function describeUnit(EquipmentUnitId $unitId, ?int $priceAtArrival, ?string $notes): void
    {
        $this->unit($unitId)->describe($priceAtArrival, $notes);
        $this->touch();
    }

    /**
     * Changes where a unit is stored.
     *
     * @param StorageLocation|null $storageLocation null to take the location of the equipment
     * @param string|null          $locationDetail  see EquipmentUnit::effectiveLocationDetail()
     *
     * @throws EquipmentException when the unit is not found, or the location belongs to another association
     */
    public function placeUnit(EquipmentUnitId $unitId, ?StorageLocation $storageLocation, ?string $locationDetail): void
    {
        $this->unit($unitId)->place($this->validStorageLocation($storageLocation), $locationDetail);
        $this->touch();
    }

    /**
     * The distinct locations where the equipment is: those of its units, or its own when it has no unit.
     *
     * @return list<StorageLocation>
     */
    public function storageLocations(): array
    {
        $locations = $this->units->isEmpty()
            ? [$this->storageLocation]
            : $this->units->map(static fn (EquipmentUnit $unit): ?StorageLocation => $unit->effectiveStorageLocation())->toArray();

        $distinct = [];
        foreach ($locations as $location) {
            if (null !== $location) {
                $distinct[(string) $location->id] = $location;
            }
        }

        return array_values($distinct);
    }

    /**
     * @return list<EquipmentUnit> the units whose effective location is the given one, sorted by label
     */
    public function unitsStoredIn(StorageLocation $location): array
    {
        return array_values(array_filter(
            $this->units(),
            static fn (EquipmentUnit $unit): bool => true === $unit->effectiveStorageLocation()?->id->equals($location->id),
        ));
    }

    /**
     * @throws EquipmentException when the unit is not found, or the transition is unknown or not allowed
     */
    public function applyUnitTransition(StateMachine $stateMachine, EquipmentUnitId $unitId, string $transition, ?string $statusComment = null): void
    {
        $this->unit($unitId)->applyTransition($stateMachine, $transition, $statusComment);
        $this->touch();
    }

    /**
     * Brings a unit to the target state with the transition that leads to it, with the status comment rules of
     * changeStateTo().
     *
     * @throws EquipmentException when the unit is not found, or no transition leads from its state to the target
     */
    public function changeUnitStateTo(StateMachine $stateMachine, EquipmentUnitId $unitId, EquipmentState $target, ?string $statusComment = null): void
    {
        $unit = $this->unit($unitId);
        $statusComment = $target->acceptsStatusComment() ? EquipmentState::validStatusComment($statusComment) : null;
        if ($target === $unit->state) {
            if (null !== $statusComment) {
                $unit->replaceStatusComment($statusComment);
                $this->touch();
            }

            return;
        }

        $this->applyUnitTransition($stateMachine, $unitId, self::transitionTo($stateMachine, $unit, $unit->state, $target), $statusComment);
    }

    /**
     * @throws EquipmentException when the unit doesn't belong to this equipment
     */
    public function unit(EquipmentUnitId $unitId): EquipmentUnit
    {
        $this->assertMode(ProcessingMode::Pooled, 'identified units');

        return $this->units->findFirst(static fn (int $key, EquipmentUnit $unit): bool => $unit->id->equals($unitId))
            ?? throw EquipmentException::unitNotFound($this->id, $unitId);
    }

    private function applyDetails(EquipmentDetails $details): void
    {
        $this->name = $details->name;
        $this->inventoryEntryDate = $details->inventoryEntryDate;
        $this->manufacturingYear = $details->manufacturingYear;
        $this->notes = $details->notes;
        $this->storageLocation = $this->validStorageLocation($details->storageLocation);
        $this->locationDetail = $details->locationDetail;
        $this->internalReference = $details->internalReference;
        $this->priceAtArrival = $details->priceAtArrival;
        $this->yearlyDecrease = $details->yearlyDecrease;
        $this->estimatedReplacementPrice = $details->estimatedReplacementPrice;
    }

    /**
     * @param array<string, mixed> $values
     */
    private function validAttributeValues(AttributeValues $attributeValues, array $values): AttributeValues
    {
        foreach ($values as $id => $value) {
            $id = (string) $id;
            $attribute = $this->category->attribute($id) ?? throw EquipmentException::unknownAttribute($id);
            $attributeValues = $attributeValues->with($id, $attribute->type->validValue($value));
        }

        return $attributeValues;
    }

    private function validStorageLocation(?StorageLocation $location): ?StorageLocation
    {
        if (null !== $location && !$location->association->id->equals($this->association->id)) {
            throw EquipmentException::storageLocationOfAnotherAssociation($location->id);
        }

        return $location;
    }

    private function assertMode(ProcessingMode $expected, string $operation): void
    {
        if ($this->category->processingMode !== $expected) {
            throw EquipmentException::wrongProcessingMode($this->category->processingMode, $operation);
        }
    }

    private static function transitionTo(StateMachine $stateMachine, object $subject, ?EquipmentState $from, EquipmentState $target): string
    {
        foreach ($stateMachine->getReachablesTransitions($subject) as $transition) {
            \assert($transition instanceof TransitionInterface);
            if ($target === $transition->getTargetState()) {
                return $transition->getName();
            }
        }

        throw EquipmentException::stateNotReachable($target, $from);
    }

    private static function validQuantity(int $quantity): int
    {
        if ($quantity < 1) {
            throw EquipmentException::invalidQuantity();
        }

        return $quantity;
    }

    private function startIn(EquipmentState $state, ?string $statusComment): void
    {
        if (!$state->isInitial()) {
            throw EquipmentException::invalidInitialState($state);
        }

        $this->state = $state;
        $this->statusComment = $state->initialStatusComment($statusComment);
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
