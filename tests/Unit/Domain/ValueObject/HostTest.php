<?php
declare(strict_types=1);

namespace App\Tests\Unit\Domain\ValueObject;

use App\Domain\Exception\ValueObjectException;
use App\Domain\ValueObject\Host;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(Host::class)]
final class HostTest extends TestCase
{
    #[TestWith(['club-voile.fr'])]
    #[TestWith(['materiel.club-voile.fr'])]
    public function testItAcceptsAValidHost(string $value): void
    {
        self::assertSame($value, new Host($value)->value);
    }

    public function testItIsLowercasedAndTrimmed(): void
    {
        self::assertSame('materiel.club-voile.fr', new Host(' Materiel.Club-Voile.FR ')->value);
    }

    #[TestWith([''])]
    #[TestWith(['https://club-voile.fr'])]
    #[TestWith(['club-voile.fr/materiel'])]
    #[TestWith(['club voile.fr'])]
    #[TestWith(['-club.fr'])]
    public function testItRejectsAnInvalidHost(string $value): void
    {
        try {
            new Host($value);
            self::fail('ValueObjectException was not thrown');
        } catch (ValueObjectException $e) {
            self::assertSame($value, $e->received);
            self::assertSame('Invalid host name', $e->reason);
        }
    }
}
