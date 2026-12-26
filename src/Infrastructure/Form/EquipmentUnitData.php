<?php
declare(strict_types=1);

namespace App\Infrastructure\Form;

use App\Domain\Model\Equipment;
use App\Domain\Model\EquipmentState;
use App\Domain\Model\EquipmentUnit;
use App\Domain\Model\StorageLocation;
use App\Domain\ValueObject\EquipmentDetails;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * The data of the form that adds a unit to a pooled equipment. The equipment is not a form field:
 * the controller sets it, and the uniqueness check of the label reads its units.
 */
final class EquipmentUnitData
{
    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Length(max: EquipmentUnit::LABEL_MAX_LENGTH, normalizer: 'trim')]
    public ?string $label = null;

    #[Assert\NotNull(message: 'Choose a state.')]
    public ?EquipmentState $state = EquipmentState::InService;

    /** In euro cents. Null when the unit takes the price at arrival of its equipment. */
    #[Assert\PositiveOrZero]
    public ?int $priceAtArrival = null;

    /** Null when the unit is in the location of its equipment. */
    public ?StorageLocation $storageLocation = null;

    #[Assert\Length(max: EquipmentDetails::LOCATION_DETAIL_MAX_LENGTH, normalizer: 'trim')]
    public ?string $locationDetail = null;

    public ?string $notes = null;

    /** For a unit that starts out of service. */
    public ?string $statusComment = null;

    /** @var array<string, mixed> the values that replace the ones of the equipment, by attribute id (ADR 0027) */
    public array $attributeValues = [];

    public function __construct(public readonly Equipment $equipment)
    {
    }

    #[Assert\Callback]
    public function validateUniqueLabel(ExecutionContextInterface $context): void
    {
        if (null !== $this->label && $this->equipment->hasUnitLabel($this->label)) {
            $context->buildViolation('This equipment already has a unit with this identifier.')
                ->atPath('label')
                ->addViolation();
        }
    }

    #[Assert\Callback]
    public function validateStatusComment(ExecutionContextInterface $context): void
    {
        if (null !== EquipmentState::validStatusComment($this->statusComment) && true !== $this->state?->acceptsStatusComment()) {
            $context->buildViolation('Only a unit that starts out of service takes a status comment.')
                ->atPath('statusComment')
                ->addViolation();
        }
    }
}
