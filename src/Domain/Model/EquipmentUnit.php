<?php
declare(strict_types=1);

namespace App\Domain\Model;

use App\Domain\Exception\EquipmentException;
use App\Domain\ValueObject\AttributeValues;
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

    /** The values that replace the ones of the equipment for this unit (ADR 0027). */
    #[Column(type: 'attribute_values', options: ['jsonb' => true])]
    public private(set) AttributeValues $attributeValues;

    #[Column(type: 'datetime_immutable')]
    public private(set) \DateTimeImmutable $createdAt;

    #[Column(type: 'datetime_immutable')]
    public private(set) \DateTimeImmutable $updatedAt;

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
    public static function validLabel(string $label): string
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
     * @internal use Equipment::describeUnit()
     */
    public function describe(?int $priceAtArrival, ?string $notes): void
    {
        $this->priceAtArrival = self::validPriceAtArrival($priceAtArrival);
        $this->notes = self::validNotes($notes);
        $this->updatedAt = Clock::get()->now();
    }

    /**
     * The value of the unit for an attribute, or the value of its equipment when the unit has none.
     */
    public function effectiveAttributeValue(string $attributeId): string|int|float|bool|null
    {
        return $this->attributeValues->get($attributeId) ?? $this->equipment->attributeValues->get($attributeId);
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
        $this->updatedAt = Clock::get()->now();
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
        $this->updatedAt = Clock::get()->now();
    }

    /**
     * @internal use Equipment::changeUnitStateTo()
     */
    public function replaceStatusComment(string $statusComment): void
    {
        \assert($this->state->acceptsStatusComment());
        $this->statusComment = $statusComment;
        $this->updatedAt = Clock::get()->now();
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
