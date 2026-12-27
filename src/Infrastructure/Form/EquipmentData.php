<?php
declare(strict_types=1);

namespace App\Infrastructure\Form;

use App\Domain\Model\Equipment;
use App\Domain\Model\EquipmentState;
use App\Domain\Model\ProcessingMode;
use App\Domain\Model\StorageLocation;
use App\Domain\ValueObject\EquipmentDetails;
use App\Domain\ValueObject\ManufacturingYear;
use App\Domain\ValueObject\YearlyDecrease;
use App\Infrastructure\Validator\ValidValueObject;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * The data of the equipment form. The processing mode is not a form field: it comes from the category,
 * and it selects the validation group of the fields of the mode (EquipmentType).
 */
final class EquipmentData
{
    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Length(max: EquipmentDetails::NAME_MAX_LENGTH, normalizer: 'trim')]
    public ?string $name = null;

    #[Assert\NotNull(message: 'Enter the inventory entry date.')]
    public ?\DateTimeImmutable $inventoryEntryDate = null;

    #[ValidValueObject(ManufacturingYear::class)]
    public ?string $manufacturingYear = null;

    /** In euro cents. */
    #[Assert\PositiveOrZero]
    public ?int $priceAtArrival = null;

    /** A percentage, such as "12,5". */
    #[ValidValueObject(YearlyDecrease::class)]
    public ?string $yearlyDecrease = null;

    /** In euro cents. */
    #[Assert\PositiveOrZero]
    public ?int $estimatedReplacementPrice = null;

    public ?StorageLocation $storageLocation = null;

    #[Assert\Length(max: EquipmentDetails::LOCATION_DETAIL_MAX_LENGTH, normalizer: 'trim')]
    public ?string $locationDetail = null;

    #[Assert\Length(max: EquipmentDetails::INTERNAL_REFERENCE_MAX_LENGTH, normalizer: 'trim')]
    public ?string $internalReference = null;

    public ?string $notes = null;

    #[Assert\NotNull(message: 'Enter the quantity.', groups: [EquipmentType::GROUP_QUANTITY])]
    #[Assert\Positive(groups: [EquipmentType::GROUP_QUANTITY])]
    public ?int $quantity = null;

    #[Assert\Length(max: Equipment::SERIAL_NUMBER_MAX_LENGTH, normalizer: 'trim', groups: [EquipmentType::GROUP_INDIVIDUAL])]
    public ?string $serialNumber = null;

    #[Assert\NotNull(message: 'Choose a state.', groups: [EquipmentType::GROUP_INITIAL_STATE])]
    public ?EquipmentState $state = EquipmentState::InService;

    /** At the creation, for an equipment that starts out of service. */
    public ?string $statusComment = null;

    /** @var array<string, mixed> the values of the attributes of the category, by attribute id (ADR 0027) */
    public array $attributeValues = [];

    public function __construct(public readonly ProcessingMode $processingMode)
    {
    }

    public static function fromEquipment(Equipment $equipment): self
    {
        $data = new self($equipment->category->processingMode);
        $data->name = $equipment->name;
        $data->inventoryEntryDate = $equipment->inventoryEntryDate;
        $data->manufacturingYear = $equipment->manufacturingYear?->value;
        $data->priceAtArrival = $equipment->priceAtArrival;
        $data->yearlyDecrease = null === $equipment->yearlyDecrease ? null : str_replace('.', ',', $equipment->yearlyDecrease->value);
        $data->estimatedReplacementPrice = $equipment->estimatedReplacementPrice;
        $data->storageLocation = $equipment->storageLocation;
        $data->locationDetail = $equipment->locationDetail;
        $data->internalReference = $equipment->internalReference;
        $data->notes = $equipment->notes;
        $data->quantity = $equipment->quantity;
        $data->serialNumber = $equipment->serialNumber;
        $data->state = $equipment->state;
        $data->attributeValues = $equipment->attributeValues->toArray();

        return $data;
    }

    #[Assert\Callback(groups: [EquipmentType::GROUP_INITIAL_STATE])]
    public function validateStatusComment(ExecutionContextInterface $context): void
    {
        if (null !== EquipmentState::validStatusComment($this->statusComment) && true !== $this->state?->acceptsStatusComment()) {
            $context->buildViolation('Only an equipment that starts out of service takes a status comment.')
                ->atPath('statusComment')
                ->addViolation();
        }
    }

    /**
     * Builds the details of the equipment from valid data.
     */
    public function details(): EquipmentDetails
    {
        \assert(null !== $this->name && null !== $this->inventoryEntryDate);

        return new EquipmentDetails(
            $this->name,
            $this->inventoryEntryDate,
            null === $this->manufacturingYear || '' === trim($this->manufacturingYear) ? null : new ManufacturingYear($this->manufacturingYear),
            $this->notes,
            $this->storageLocation,
            $this->locationDetail,
            $this->internalReference,
            $this->priceAtArrival,
            null === $this->yearlyDecrease || '' === trim($this->yearlyDecrease) ? null : new YearlyDecrease($this->yearlyDecrease),
            $this->estimatedReplacementPrice,
        );
    }
}
