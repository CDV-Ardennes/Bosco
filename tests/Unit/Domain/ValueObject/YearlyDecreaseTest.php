<?php
declare(strict_types=1);

namespace App\Tests\Unit\Domain\ValueObject;

use App\Domain\Exception\ValueObjectException;
use App\Domain\ValueObject\YearlyDecrease;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(YearlyDecrease::class)]
final class YearlyDecreaseTest extends TestCase
{
    #[TestWith(['12', 1200, '12.00'])]
    #[TestWith(['12,5', 1250, '12.50'])]
    #[TestWith([' 8.25 ', 825, '8.25'])]
    #[TestWith(['0', 0, '0.00'])]
    #[TestWith(['100', 10000, '100.00'])]
    #[TestWith(['100,00', 10000, '100.00'])]
    #[TestWith(['007', 700, '7.00'])]
    public function testItAcceptsAPercentageFrom0To100WithTwoDecimalsAtMost(string $value, int $hundredths, string $normalized): void
    {
        $decrease = new YearlyDecrease($value);

        self::assertSame($hundredths, $decrease->hundredths);
        self::assertSame($normalized, $decrease->value);
    }

    #[TestWith([''])]
    #[TestWith(['-1'])]
    #[TestWith(['100.01'])]
    #[TestWith(['101'])]
    #[TestWith(['12.345'])]
    #[TestWith(['12 %'])]
    #[TestWith(['douze'])]
    #[TestWith(['1e2'])]
    public function testItRejectsAnInvalidPercentage(string $value): void
    {
        try {
            new YearlyDecrease($value);
            self::fail('ValueObjectException was not thrown');
        } catch (ValueObjectException $e) {
            self::assertSame($value, $e->received);
            self::assertSame('Invalid yearly decrease', $e->reason);
        }
    }

    #[TestWith(['2016-02-14', 100_000], 'the day before the first anniversary')]
    #[TestWith(['2016-02-15', 90_000], 'the first anniversary')]
    #[TestWith(['2017-02-15', 80_000], 'the second anniversary')]
    #[TestWith(['2025-02-14', 10_000], 'the day before the tenth anniversary')]
    #[TestWith(['2025-02-15', 0], 'the tenth anniversary')]
    #[TestWith(['2027-02-15', 0], 'the floor at 0')]
    #[TestWith(['2015-02-15', 100_000], 'the entry date')]
    #[TestWith(['2014-06-01', 100_000], 'a date before the entry date')]
    public function testItRemovesThePercentageOfThePriceForEachFullYear(string $on, int $expected): void
    {
        $decrease = new YearlyDecrease('10');

        self::assertSame($expected, $decrease->valueAfter(100_000, new \DateTimeImmutable('2015-02-15'), new \DateTimeImmutable($on.' 18:30:00')));
    }

    public function testItRoundsTheDecreaseHalfUpToTheCent(): void
    {
        $entryDate = new \DateTimeImmutable('2020-01-01');
        $on = new \DateTimeImmutable('2021-01-01');

        // 12.5 % of 1.99 € is 0.24875 €: the decrease is 0.25 €.
        self::assertSame(174, new YearlyDecrease('12,5')->valueAfter(199, $entryDate, $on));
        // 12.5 % of 0.04 € is exactly 0.005 €: the decrease is rounded up to 0.01 €.
        self::assertSame(3, new YearlyDecrease('12,5')->valueAfter(4, $entryDate, $on));
    }

    public function testAnEntryDateOn29FebruaryHasItsAnniversaryOn1MarchOfACommonYear(): void
    {
        $decrease = new YearlyDecrease('10');
        $entryDate = new \DateTimeImmutable('2024-02-29');

        self::assertSame(1000, $decrease->valueAfter(1000, $entryDate, new \DateTimeImmutable('2025-02-28')));
        self::assertSame(900, $decrease->valueAfter(1000, $entryDate, new \DateTimeImmutable('2025-03-01')));
    }
}
