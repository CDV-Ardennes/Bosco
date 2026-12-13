<?php
declare(strict_types=1);

namespace App\Tests\Unit\Domain\ValueObject;

use App\Domain\Exception\EquipmentException;
use App\Domain\ValueObject\EquipmentDetails;
use App\Domain\ValueObject\ManufacturingYear;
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
        );

        self::assertSame('Gilets 50 N', $details->name);
        self::assertEquals(new \DateTimeImmutable('2024-03-15 00:00:00'), $details->inventoryEntryDate);
        self::assertSame('2022', $details->manufacturingYear?->value);
        self::assertSame('Taille adulte', $details->notes);
        self::assertSame('Hangar', $details->location);
        self::assertSame('GIL-01', $details->internalReference);
        self::assertSame(4500, $details->purchaseValue);
    }

    public function testEmptyOptionalTextsAreStoredAsNull(): void
    {
        $details = new EquipmentDetails('Gilets', new \DateTimeImmutable('2024-03-15'), null, ' ', '', null);

        self::assertNull($details->manufacturingYear);
        self::assertNull($details->notes);
        self::assertNull($details->location);
        self::assertNull($details->internalReference);
        self::assertNull($details->purchaseValue);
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

    public function testItAcceptsAPurchaseValueOfZero(): void
    {
        self::assertSame(0, new EquipmentDetails('Gilets', new \DateTimeImmutable(), purchaseValue: 0)->purchaseValue);
    }

    public function testItRejectsANegativePurchaseValue(): void
    {
        $this->expectExceptionObject(EquipmentException::negativePurchaseValue());

        new EquipmentDetails('Gilets', new \DateTimeImmutable(), purchaseValue: -1);
    }
}
