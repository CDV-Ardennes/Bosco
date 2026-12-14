<?php
declare(strict_types=1);

namespace App\Domain\ValueObject;

use App\Domain\Exception\EquipmentException;

/**
 * The attributes that every piece of equipment has, whatever the processing mode of its category.
 *
 * Text values are trimmed, and an empty text becomes null.
 */
final readonly class EquipmentDetails
{
    public const int NAME_MAX_LENGTH = 255;
    public const int LOCATION_MAX_LENGTH = 255;
    public const int INTERNAL_REFERENCE_MAX_LENGTH = 100;

    public private(set) string $name;
    public private(set) \DateTimeImmutable $inventoryEntryDate;
    public private(set) ?string $notes;
    public private(set) ?string $location;
    public private(set) ?string $internalReference;

    /**
     * @param int|null $priceAtArrival            the value of one item when it entered the inventory, in euro cents
     * @param int|null $estimatedReplacementPrice what one item would cost today, in euro cents
     */
    public function __construct(
        string $name,
        \DateTimeImmutable $inventoryEntryDate,
        public private(set) ?ManufacturingYear $manufacturingYear = null,
        ?string $notes = null,
        ?string $location = null,
        ?string $internalReference = null,
        public private(set) ?int $priceAtArrival = null,
        public private(set) ?YearlyDecrease $yearlyDecrease = null,
        public private(set) ?int $estimatedReplacementPrice = null,
    ) {
        $name = trim($name);
        if ('' === $name) {
            throw EquipmentException::emptyName();
        }
        if (mb_strlen($name) > self::NAME_MAX_LENGTH) {
            throw EquipmentException::textTooLong('name', self::NAME_MAX_LENGTH);
        }
        if (null !== $priceAtArrival && $priceAtArrival < 0) {
            throw EquipmentException::negativePriceAtArrival();
        }
        if (null !== $estimatedReplacementPrice && $estimatedReplacementPrice < 0) {
            throw EquipmentException::negativeReplacementPrice();
        }

        $this->name = $name;
        $this->inventoryEntryDate = $inventoryEntryDate->setTime(0, 0);
        $this->notes = self::optionalText($notes);
        $this->location = self::optionalText($location, 'location', self::LOCATION_MAX_LENGTH);
        $this->internalReference = self::optionalText($internalReference, 'internal reference', self::INTERNAL_REFERENCE_MAX_LENGTH);
    }

    private static function optionalText(?string $value, string $field = '', ?int $maxLength = null): ?string
    {
        $value = trim($value ?? '');
        if ('' === $value) {
            return null;
        }
        if (null !== $maxLength && mb_strlen($value) > $maxLength) {
            throw EquipmentException::textTooLong($field, $maxLength);
        }

        return $value;
    }
}
