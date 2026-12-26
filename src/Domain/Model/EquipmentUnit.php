<?php
declare(strict_types=1);

namespace App\Domain\Model;

use App\Domain\Exception\EquipmentException;
use App\Domain\ValueObject\AttributeValues;
use App\Domain\ValueObject\EquipmentDetails;
use App\Domain\ValueObject\Id\EquipmentUnitId;
use App\Domain\ValueObject\ShortCode;
use Doctrine\ORM\Mapping\Column;
use Doctrine\ORM\Mapping\Entity;
use Doctrine\ORM\Mapping\Id;
use Doctrine\ORM\Mapping\JoinColumn;
use Doctrine\ORM\Mapping\ManyToOne;
use Doctrine\ORM\Mapping\Table;
use Doctrine\ORM\Mapping\UniqueConstraint;
use Finite\Exception\TransitionNotReachableException;
use Finite\StateMachine;
use Symfony\Component\Clock\Clock;

/**
 * An identified unit of a pooled equipment, such as the life jacket "M2". It has its own lifecycle state.
 *
 * Only the Equipment aggregate creates and changes its units.
 */
#[Entity]
#[Table(name: 'equipment_unit')]
#[UniqueConstraint(name: 'equipment_unit_label', columns: ['equipment_id', 'label'])]
#[UniqueConstraint(name: 'equipment_unit_short_code', columns: ['short_code'])]
class EquipmentUnit
{
    use Timestamps;

    public const int LABEL_MAX_LENGTH = 50;

    #[Id]
    #[Column(type: 'equipment_unit_id')]
    public private(set) EquipmentUnitId $id;

    #[ManyToOne(targetEntity: Equipment::class, inversedBy: 'units')]
    #[JoinColumn(name: 'equipment_id', nullable: false, onDelete: 'CASCADE')]
    public private(set) Equipment $equipment;

    #[Column(length: self::LABEL_MAX_LENGTH)]
    public private(set) string $label;

    /** Unique across all associations, because the short URL of the QR code has no slug (ADR 0029). It never changes. */
    #[Column(type: 'short_code', length: ShortCode::LENGTH, options: ['fixed' => true])]
    public private(set) ShortCode $shortCode;

    #[Column(length: 16, enumType: EquipmentState::class)]
    public private(set) EquipmentState $state;

    /** In euro cents. Null when the unit takes the price at arrival of its equipment. */
    #[Column(nullable: true)]
    public private(set) ?int $priceAtArrival;

    /** Why the unit is out of service or in maintenance. Null in the other states (ADR 0012). */
    #[Column(type: 'text', nullable: true)]
    public private(set) ?string $statusComment = null;

    /** What the unit has of its own, such as its size or its condition. */
    #[Column(type: 'text', nullable: true)]
    public private(set) ?string $notes = null;

    /** Null when the unit is in the location of its equipment. */
    #[ManyToOne(targetEntity: StorageLocation::class)]
    #[JoinColumn(name: 'storage_location_id', nullable: true)]
    public private(set) ?StorageLocation $storageLocation = null;

    #[Column(length: EquipmentDetails::LOCATION_DETAIL_MAX_LENGTH, nullable: true)]
    public private(set) ?string $locationDetail = null;

    /** The values that replace the ones of the equipment for this unit (ADR 0027). */
    #[Column(type: 'attribute_values', options: ['jsonb' => true])]
    public private(set) AttributeValues $attributeValues;

    /**
     * @internal use Equipment::addUnit()
     */
    public function __construct(
        Equipment $equipment,
        string $label,
        EquipmentState $state,
        ?int $priceAtArrival = null,
        ?string $notes = null,
        ?string $statusComment = null,
    ) {
        if (!$state->isInitial()) {
            throw EquipmentException::invalidInitialState($state);
        }

        $this->id = EquipmentUnitId::create();
        $this->equipment = $equipment;
        $this->label = self::validLabel($label);
        $this->shortCode = ShortCode::generate();
        $this->state = $state;
        $this->statusComment = $state->initialStatusComment($statusComment);
        $this->priceAtArrival = self::validPriceAtArrival($priceAtArrival);
        $this->notes = self::validNotes($notes);
        $this->attributeValues = new AttributeValues();
        $this->createdAt = $this->updatedAt = Clock::get()->now();
    }

    /**
     * Replaces the generated short code, when another unit already has it. The unit must not be saved yet.
     *
     * @internal use EquipmentRepository::save()
     */
    public function drawNewShortCode(): void
    {
        $this->shortCode = ShortCode::generate();
    }

    /**
     * Trims the label, and checks that it is not empty and not too long.
     */
    private static function validLabel(string $label): string
    {
        $label = trim($label);
        if ('' === $label) {
            throw EquipmentException::emptyUnitLabel();
        }
        if (mb_strlen($label) > self::LABEL_MAX_LENGTH) {
            throw EquipmentException::unitLabelTooLong(self::LABEL_MAX_LENGTH);
        }

        return $label;
    }

    /**
     * The price at arrival of the unit, or the price of its equipment when the unit has none.
     *
     * @return int|null in euro cents
     */
    public function effectivePriceAtArrival(): ?int
    {
        return $this->priceAtArrival ?? $this->equipment->priceAtArrival;
    }

    /**
     * The current value of the unit: its effective price at arrival, with the yearly decrease and the inventory entry
     * date of its equipment. Null when neither the unit nor the equipment has a price.
     *
     * @return int|null in euro cents
     */
    public function currentValue(): ?int
    {
        $price = $this->effectivePriceAtArrival();

        return null === $price ? null : $this->equipment->valueOf($price);
    }

    /**
     * The location of the unit, or the one of its equipment when the unit has none.
     */
    public function effectiveStorageLocation(): ?StorageLocation
    {
        return $this->storageLocation ?? $this->equipment->storageLocation;
    }

    /**
     * The detail of the unit, or the one of its equipment. The detail of the equipment is about the location of the
     * equipment, so it doesn't apply to a unit that has its own location (ADR 0012).
     */
    public function effectiveLocationDetail(): ?string
    {
        return $this->locationDetail ?? (null === $this->storageLocation ? $this->equipment->locationDetail : null);
    }

    /**
     * @internal use Equipment::describeUnit()
     */
    public function describe(?int $priceAtArrival, ?string $notes): void
    {
        $this->priceAtArrival = self::validPriceAtArrival($priceAtArrival);
        $this->notes = self::validNotes($notes);
        $this->touch();
    }

    /**
     * @internal use Equipment::placeUnit(), which checks the association of the location
     */
    public function place(?StorageLocation $storageLocation, ?string $locationDetail): void
    {
        $this->storageLocation = $storageLocation;
        $this->locationDetail = EquipmentDetails::validLocationDetail($locationDetail);
        $this->touch();
    }

    /**
     * @internal use Equipment::changeUnitAttributeValues() or Equipment::applyAttributeChange()
     */
    public function replaceAttributeValues(AttributeValues $attributeValues): void
    {
        if ($attributeValues->equals($this->attributeValues)) {
            return;
        }
        $this->attributeValues = $attributeValues;
        $this->touch();
    }

    /**
     * @internal use Equipment::applyUnitTransition()
     */
    public function applyTransition(StateMachine $stateMachine, string $transition, ?string $statusComment = null): void
    {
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
     * @internal use Equipment::changeUnitStateTo()
     */
    public function replaceStatusComment(string $statusComment): void
    {
        \assert($this->state->acceptsStatusComment());
        $this->statusComment = $statusComment;
        $this->touch();
    }

    /**
     * Trims the notes. Empty notes are no notes.
     */
    private static function validNotes(?string $notes): ?string
    {
        $notes = null === $notes ? null : trim($notes);

        return '' === $notes ? null : $notes;
    }

    private static function validPriceAtArrival(?int $priceAtArrival): ?int
    {
        if (null !== $priceAtArrival && $priceAtArrival < 0) {
            throw EquipmentException::negativePriceAtArrival();
        }

        return $priceAtArrival;
    }
}
