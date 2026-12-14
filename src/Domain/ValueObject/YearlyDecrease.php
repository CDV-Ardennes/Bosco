<?php
declare(strict_types=1);

namespace App\Domain\ValueObject;

use App\Domain\Exception\ValueObjectException;

/**
 * The percentage of its price at arrival that a piece of equipment loses each full year after its inventory entry
 * date (ADR 0012): from 0 to 100, with at most two decimals. A comma or a dot separates the decimals.
 *
 * The amounts are in euro cents, and the computation uses integers only.
 */
final readonly class YearlyDecrease
{
    /** The percentage × 100: 1250 for 12.5 %. */
    public private(set) int $hundredths;

    /** The percentage with two decimals and a dot, such as "12.50": the value of the database column. */
    public private(set) string $value;

    public function __construct(string $value)
    {
        $normalized = str_replace(',', '.', trim($value));

        if (!preg_match('/^([0-9]{1,3})(?:\.([0-9]{1,2}))?$/', $normalized, $matches)) {
            throw new ValueObjectException($value, 'Invalid yearly decrease');
        }

        $hundredths = (int) $matches[1] * 100 + (int) str_pad($matches[2] ?? '', 2, '0');
        if ($hundredths > 10000) {
            throw new ValueObjectException($value, 'Invalid yearly decrease');
        }

        $this->hundredths = $hundredths;
        $this->value = \sprintf('%d.%02d', intdiv($hundredths, 100), $hundredths % 100);
    }

    /**
     * The value of a price after the full years between the entry date and a date. A year is full on the anniversary
     * of the entry date. The decrease is linear, rounded half up to the cent, and the value never goes below 0.
     *
     * @param int $price in euro cents
     *
     * @return int in euro cents
     */
    public function valueAfter(int $price, \DateTimeImmutable $entryDate, \DateTimeImmutable $on): int
    {
        $entryDate = $entryDate->setTime(0, 0);
        $on = $on->setTimezone($entryDate->getTimezone())->setTime(0, 0);
        if ($on <= $entryDate) {
            return $price;
        }

        $years = $entryDate->diff($on)->y;
        $decrease = intdiv($price * $this->hundredths * $years * 2 + 10000, 20000);

        return max(0, $price - $decrease);
    }
}
