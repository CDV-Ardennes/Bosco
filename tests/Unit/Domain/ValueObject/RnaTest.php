<?php
declare(strict_types=1);

namespace App\Tests\Unit\Domain\ValueObject;

use App\Domain\Exception\ValueObjectException;
use App\Domain\ValueObject\Rna;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(Rna::class)]
final class RnaTest extends TestCase
{
    #[TestWith(['W751234567'])]
    #[TestWith(['W2A1002345'])]
    #[TestWith(['W2B1002345'])]
    public function testItAcceptsAValidRna(string $value): void
    {
        self::assertSame($value, new Rna($value)->value);
    }

    public function testItIsUppercasedAndTrimmed(): void
    {
        self::assertSame('W2A1002345', new Rna(' w2a1002345 ')->value);
    }

    #[TestWith([''])]
    #[TestWith(['751234567'])]
    #[TestWith(['X751234567'])]
    #[TestWith(['W75123456'])]
    #[TestWith(['W7512345678'])]
    #[TestWith(['W7C1234567'])]
    public function testItRejectsAnInvalidRna(string $value): void
    {
        try {
            new Rna($value);
            self::fail('ValueObjectException was not thrown');
        } catch (ValueObjectException $e) {
            self::assertSame($value, $e->received);
            self::assertSame('Invalid RNA number', $e->reason);
        }
    }
}
