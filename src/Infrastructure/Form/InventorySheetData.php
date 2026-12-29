<?php
declare(strict_types=1);

namespace App\Infrastructure\Form;

use App\Domain\Model\EquipmentState;
use App\Domain\Model\EquipmentUnit;
use App\Domain\Model\Inventory;
use App\Domain\Model\InventorySheet;
use App\Domain\Model\ProcessingMode;
use App\Infrastructure\Validator\Photo;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * The data of the form of an inventory sheet. The inventory is not a form field: the controller sets it, and the
 * processing mode of its equipment selects the fields and the validation group (InventorySheetType).
 */
final class InventorySheetData
{
    public const string PRESENT = 'present';
    public const string OUT_OF_SERVICE = 'out_of_service';
    public const string MISSING = 'missing';

    /** Set by the controller when a draft is edited: its unit doesn't change. */
    #[Assert\NotNull(message: 'Choose a unit.', groups: [InventorySheetType::GROUP_UNIT])]
    public ?EquipmentUnit $unit = null;

    #[Assert\NotNull(message: 'Enter the counted quantity.', groups: [InventorySheetType::GROUP_QUANTITY])]
    #[Assert\Positive(groups: [InventorySheetType::GROUP_QUANTITY])]
    public ?int $quantity = null;

    /** PRESENT, OUT_OF_SERVICE or MISSING, for a unit. */
    #[Assert\NotNull(message: 'Choose a result.', groups: [InventorySheetType::GROUP_POOLED])]
    #[Assert\Choice(choices: [self::PRESENT, self::OUT_OF_SERVICE, self::MISSING], groups: [InventorySheetType::GROUP_POOLED])]
    public ?string $unitResult = self::PRESENT;

    #[Assert\NotNull(message: 'Choose a state.', groups: [InventorySheetType::GROUP_INDIVIDUAL])]
    public ?EquipmentState $state = null;

    public ?string $comment = null;

    #[Photo]
    public ?UploadedFile $photo = null;

    public function __construct(public readonly Inventory $inventory)
    {
        $this->state = $inventory->equipment->state;
    }

    public static function fromSheet(InventorySheet $sheet): self
    {
        $data = new self($sheet->inventory);
        $data->unit = $sheet->unit;
        $data->quantity = $sheet->quantity;
        $data->unitResult = match (true) {
            EquipmentState::Missing === $sheet->state => self::MISSING,
            EquipmentState::OutOfService === $sheet->state && EquipmentState::OutOfService !== $sheet->unit?->state => self::OUT_OF_SERVICE,
            default => self::PRESENT,
        };
        $data->state = $sheet->state;
        $data->comment = $sheet->comment;

        return $data;
    }

    public function processingMode(): ProcessingMode
    {
        return $this->inventory->equipment->category->processingMode;
    }

    /**
     * The states that an individual equipment can be found in: its state, and the states that one transition reaches.
     *
     * @return list<EquipmentState>
     */
    public function stateChoices(): array
    {
        $current = $this->inventory->equipment->state;
        if (ProcessingMode::Individual !== $this->processingMode() || null === $current) {
            return [];
        }

        return array_values(array_filter(
            EquipmentState::cases(),
            static fn (EquipmentState $state): bool => $state === $current || $current->canReach($state),
        ));
    }

    /**
     * The state that the sheet records: from the result of a unit, or the chosen state of an individual equipment.
     */
    public function resultState(): ?EquipmentState
    {
        return match ($this->processingMode()) {
            ProcessingMode::Quantity => null,
            ProcessingMode::Pooled => null === $this->unit ? null : match ($this->unitResult) {
                self::OUT_OF_SERVICE => EquipmentState::OutOfService,
                self::MISSING => EquipmentState::Missing,
                default => Inventory::presentState($this->unit),
            },
            ProcessingMode::Individual => $this->state,
        };
    }

    /**
     * Refuses a state that no transition reaches, so that saving the sheet as a draft and validating it later can't
     * fail on the transition.
     */
    #[Assert\Callback]
    public function validateTransition(ExecutionContextInterface $context): void
    {
        $target = $this->resultState();
        $current = ProcessingMode::Pooled === $this->processingMode() ? $this->unit?->state : $this->inventory->equipment->state;
        if (null === $target || null === $current || $target === $current || $current->canReach($target)) {
            return;
        }

        $context->buildViolation('This change of state is not possible from the current state.')
            ->atPath(ProcessingMode::Pooled === $this->processingMode() ? 'unitResult' : 'state')
            ->addViolation();
    }
}
