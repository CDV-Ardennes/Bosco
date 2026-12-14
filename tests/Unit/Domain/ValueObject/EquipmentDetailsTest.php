<?php
declare(strict_types=1);

namespace App\Tests\Unit\Domain\ValueObject;

use App\Domain\Exception\EquipmentException;
use App\Domain\ValueObject\EquipmentDetails;
use App\Domain\ValueObject\ManufacturingYear;
use App\Domain\ValueObject\YearlyDecrease;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(EquipmentDetails::class)]
final class EquipmentDetailsTest extends TestCase
{
    public function testItKeepsTheTrimmedValues(): void
    {
        $details = new EquipmentDetails(
            '  Gilets 50 N  ',
            new \DateTimeImmutable('2024-03-15 14:30:00'),
            new ManufacturingYear('2022'),
            ' Taille adulte ',
            ' Hangar ',
            ' GIL-01 ',
            4500,
            new YearlyDecrease('12,5'),
            6000,
        );

        self::assertSame('Gilets 50 N', $details->name);
        self::assertEquals(new \DateTimeImmutable('2024-03-15 00:00:00'), $details->inventoryEntryDate);
        self::assertSame('2022', $details->manufacturingYear?->value);
        self::assertSame('Taille adulte', $details->notes);
        self::assertSame('Hangar', $details->location);
        self::assertSame('GIL-01', $details->internalReference);
        self::assertSame(4500, $details->priceAtArrival);
        self::assertSame(1250, $details->yearlyDecrease?->hundredths);
        self::assertSame(6000, $details->estimatedReplacementPrice);
    }

    public function testEmptyOptionalTextsAreStoredAsNull(): void
    {
        $details = new EquipmentDetails('Gilets', new \DateTimeImmutable('2024-03-15'), null, ' ', '', null);

        self::assertNull($details->manufacturingYear);
        self::assertNull($details->notes);
        self::assertNull($details->location);
        self::assertNull($details->internalReference);
        self::assertNull($details->priceAtArrival);
        self::assertNull($details->yearlyDecrease);
        self::assertNull($details->estimatedReplacementPrice);
    }

    #[TestWith([''])]
    #[TestWith(['   '])]
    public function testItRejectsAnEmptyName(string $name): void
    {
        $this->expectExceptionObject(EquipmentException::emptyName());

        new EquipmentDetails($name, new \DateTimeImmutable());
    }

    public function testItRejectsATooLongName(): void
    {
        $this->expectException(EquipmentException::class);

        new EquipmentDetails(str_repeat('é', EquipmentDetails::NAME_MAX_LENGTH + 1), new \DateTimeImmutable());
    }

    public function testItRejectsATooLongInternalReference(): void
    {
        $this->expectException(EquipmentException::class);

        new EquipmentDetails('Gilets', new \DateTimeImmutable(), internalReference: str_repeat('a', EquipmentDetails::INTERNAL_REFERENCE_MAX_LENGTH + 1));
    }

    public function testItAcceptsPricesOfZero(): void
    {
        $details = new EquipmentDetails('Gilets', new \DateTimeImmutable(), priceAtArrival: 0, estimatedReplacementPrice: 0);

        self::assertSame(0, $details->priceAtArrival);
        self::assertSame(0, $details->estimatedReplacementPrice);
    }

    public function testItRejectsANegativePriceAtArrival(): void
    {
        $this->expectExceptionObject(EquipmentException::negativePriceAtArrival());

        new EquipmentDetails('Gilets', new \DateTimeImmutable(), priceAtArrival: -1);
    }

    public function testItRejectsANegativeReplacementPrice(): void
    {
        $this->expectExceptionObject(EquipmentException::negativeReplacementPrice());

        new EquipmentDetails('Gilets', new \DateTimeImmutable(), estimatedReplacementPrice: -1);
    }
}
