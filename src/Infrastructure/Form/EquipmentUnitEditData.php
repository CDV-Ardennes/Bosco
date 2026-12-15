<?php
declare(strict_types=1);

namespace App\Infrastructure\Form;

use App\Domain\Model\EquipmentUnit;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The data of the form that changes the price at arrival and the notes of a unit.
 */
final class EquipmentUnitEditData
{
    /** In euro cents. Null when the unit takes the price at arrival of its equipment. */
    #[Assert\PositiveOrZero]
    public ?int $priceAtArrival = null;

    public ?string $notes = null;

    public static function fromUnit(EquipmentUnit $unit): self
    {
        $data = new self();
        $data->priceAtArrival = $unit->priceAtArrival;
        $data->notes = $unit->notes;

        return $data;
    }
}
