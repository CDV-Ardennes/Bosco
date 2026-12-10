<?php
declare(strict_types=1);

namespace App\Tests\Unit\Domain\ValueObject;

use App\Domain\Exception\ValueObjectException;
use App\Domain\ValueObject\Slug;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(Slug::class)]
final class SlugTest extends TestCase
{
    #[TestWith(['club'])]
    #[TestWith(['club-de-voile-2'])]
    #[TestWith(['42'])]
    public function testItAcceptsAValidSlug(string $value): void
    {
        self::assertSame($value, new Slug($value)->value);
    }

    #[TestWith([''])]
    #[TestWith(['Club'])]
    #[TestWith(['club de voile'])]
    #[TestWith(['-club'])]
    #[TestWith(['club-'])]
    #[TestWith(['club--voile'])]
    #[TestWith(['clùb'])]
    public function testItRejectsAnInvalidSlug(string $value): void
    {
        try {
            new Slug($value);
            self::fail('ValueObjectException was not thrown');
        } catch (ValueObjectException $e) {
            self::assertSame($value, $e->received);
            self::assertSame('Invalid slug', $e->reason);
        }
    }

    public function testItRejectsATooLongSlug(): void
    {
        $this->expectException(ValueObjectException::class);

        new Slug(str_repeat('a', Slug::MAX_LENGTH + 1));
    }
}
