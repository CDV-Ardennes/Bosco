<?php
declare(strict_types=1);

namespace App\Infrastructure\Form;

use App\Domain\Model\EquipmentUnit;
use App\Domain\Model\StorageLocation;
use App\Domain\ValueObject\EquipmentDetails;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The data of the form that changes the price at arrival, the location, the notes and the attribute values of a unit.
 */
final class EquipmentUnitEditData
{
    /** In euro cents. Null when the unit takes the price at arrival of its equipment. */
    #[Assert\PositiveOrZero]
    public ?int $priceAtArrival = null;

    /** Null when the unit is in the location of its equipment. */
    public ?StorageLocation $storageLocation = null;

    #[Assert\Length(max: EquipmentDetails::LOCATION_DETAIL_MAX_LENGTH, normalizer: 'trim')]
    public ?string $locationDetail = null;

    public ?string $notes = null;

    /** @var array<string, mixed> the values that replace the ones of the equipment, by attribute id (ADR 0027) */
    public array $attributeValues = [];

    public static function fromUnit(EquipmentUnit $unit): self
    {
        $data = new self();
        $data->priceAtArrival = $unit->priceAtArrival;
        $data->storageLocation = $unit->storageLocation;
        $data->locationDetail = $unit->locationDetail;
        $data->notes = $unit->notes;
        $data->attributeValues = $unit->attributeValues->toArray();

        return $data;
    }
}
