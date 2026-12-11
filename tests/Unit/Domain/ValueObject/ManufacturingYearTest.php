<?php
declare(strict_types=1);

namespace App\Tests\Unit\Domain\ValueObject;

use App\Domain\Exception\ValueObjectException;
use App\Domain\ValueObject\ManufacturingYear;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

#[CoversClass(ManufacturingYear::class)]
final class ManufacturingYearTest extends TestCase
{
    use ClockSensitiveTrait;

    #[TestWith(['1987', '1987'])]
    #[TestWith([' 2026 ', '2026'])]
    public function testItAcceptsAYearUntilTheCurrentYear(string $value, string $expected): void
    {
        self::mockTime('2026-12-11 10:00:00');

        self::assertSame($expected, new ManufacturingYear($value)->value);
    }

    #[TestWith([''])]
    #[TestWith(['87'])]
    #[TestWith(['19870'])]
    #[TestWith(['2O22'])]
    #[TestWith(['2027'])]
    public function testItRejectsAnInvalidYear(string $value): void
    {
        self::mockTime('2026-12-11 10:00:00');

        try {
            new ManufacturingYear($value);
            self::fail('ValueObjectException was not thrown');
        } catch (ValueObjectException $e) {
            self::assertSame($value, $e->received);
            self::assertSame('Invalid manufacturing year', $e->reason);
        }
    }
}
