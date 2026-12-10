<?php
declare(strict_types=1);

namespace App\Tests\Unit\Domain\ValueObject;

use App\Domain\Exception\ValueObjectException;
use App\Domain\ValueObject\Siret;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(Siret::class)]
final class SiretTest extends TestCase
{
    #[TestWith(['73282932000074'])]
    #[TestWith(['44306184100047'])]
    public function testItAcceptsASiretWithAValidLuhnKey(string $value): void
    {
        self::assertSame($value, new Siret($value)->value);
    }

    public function testItIgnoresSpaces(): void
    {
        self::assertSame('73282932000074', new Siret('732 829 320 00074')->value);
    }

    public function testItAcceptsALaPosteSiretWhoseDigitsSumToAMultipleOfFive(): void
    {
        // 3+5+6+0+0+0+0+0+0+0+0+0+1+5 = 20. The Luhn check fails on this number.
        self::assertSame('35600000000015', new Siret('35600000000015')->value);
    }

    #[TestWith([''])]
    #[TestWith(['7328293200007'])]
    #[TestWith(['732829320000745'])]
    #[TestWith(['7328293200007A'])]
    #[TestWith(['73282932000075'])]
    #[TestWith(['35600000000016'])]
    public function testItRejectsAnInvalidSiret(string $value): void
    {
        try {
            new Siret($value);
            self::fail('ValueObjectException was not thrown');
        } catch (ValueObjectException $e) {
            self::assertSame($value, $e->received);
            self::assertSame('Invalid SIRET number', $e->reason);
        }
    }
}
