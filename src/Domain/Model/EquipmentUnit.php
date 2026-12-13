<?php
declare(strict_types=1);

namespace App\Domain\Model;

use App\Domain\Exception\EquipmentException;
use App\Domain\ValueObject\Id\EquipmentUnitId;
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

    #[Column(length: 16, enumType: EquipmentState::class)]
    public private(set) EquipmentState $state;

    #[Column(type: 'datetime_immutable')]
    public private(set) \DateTimeImmutable $createdAt;

    #[Column(type: 'datetime_immutable')]
    public private(set) \DateTimeImmutable $updatedAt;

    /**
     * @internal use Equipment::addUnit()
     */
    public function __construct(Equipment $equipment, string $label, EquipmentState $state)
    {
        if (!$state->isInitial()) {
            throw EquipmentException::invalidInitialState($state);
        }

        $this->id = EquipmentUnitId::create();
        $this->equipment = $equipment;
        $this->label = self::validLabel($label);
        $this->state = $state;
        $this->createdAt = $this->updatedAt = Clock::get()->now();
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
     * @internal use Equipment::applyUnitTransition()
     */
    public function applyTransition(StateMachine $stateMachine, string $transition): void
    {
        try {
            $stateMachine->apply($this, $transition);
        } catch (TransitionNotReachableException) {
            throw EquipmentException::transitionNotAllowed($transition, $this->state);
        }

        $this->updatedAt = Clock::get()->now();
    }
}
