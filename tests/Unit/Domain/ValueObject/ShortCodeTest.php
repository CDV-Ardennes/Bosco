<?php
declare(strict_types=1);

namespace App\Tests\Unit\Domain\ValueObject;

use App\Domain\Exception\ValueObjectException;
use App\Domain\ValueObject\ShortCode;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(ShortCode::class)]
final class ShortCodeTest extends TestCase
{
    #[TestWith(['7KQ2MX'])]
    #[TestWith(['000000'])]
    #[TestWith(['ZZZZZZ'])]
    public function testItAcceptsAValidCode(string $value): void
    {
        self::assertSame($value, new ShortCode($value)->value);
    }

    #[TestWith([''])]
    #[TestWith(['7kq2mx'])]
    #[TestWith(['7KQ2M'])]
    #[TestWith(['7KQ2MXA'])]
    #[TestWith(['7KQ2MI'])]
    #[TestWith(['7KQ2ML'])]
    #[TestWith(['7KQ2MO'])]
    #[TestWith(['7KQ2MU'])]
    #[TestWith(['7KQ-MX'])]
    public function testItRejectsAnInvalidCode(string $value): void
    {
        try {
            new ShortCode($value);
            self::fail('ValueObjectException was not thrown');
        } catch (ValueObjectException $e) {
            self::assertSame($value, $e->received);
            self::assertSame('Invalid short code', $e->reason);
        }
    }

    public function testItGeneratesCodesOfTheAlphabet(): void
    {
        $codes = [];
        for ($i = 0; $i < 100; ++$i) {
            $codes[] = ShortCode::generate()->value;
        }

        foreach ($codes as $code) {
            self::assertMatchesRegularExpression('/^[0-9A-HJKMNP-TV-Z]{6}$/', $code);
        }
        self::assertGreaterThan(1, \count(array_unique($codes)));
    }
}
