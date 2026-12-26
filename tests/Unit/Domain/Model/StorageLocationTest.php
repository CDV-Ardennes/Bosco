<?php
declare(strict_types=1);

namespace App\Tests\Unit\Domain\Model;

use App\Domain\Exception\StorageLocationException;
use App\Domain\Model\Association;
use App\Domain\Model\StorageLocation;
use App\Domain\Service\SlugGenerator;
use App\Domain\ValueObject\Slug;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

#[CoversClass(StorageLocation::class)]
final class StorageLocationTest extends TestCase
{
    use ClockSensitiveTrait;

    public function testItIsCreatedThenRenamedWithATrimmedName(): void
    {
        $clock = self::mockTime('2026-12-26 10:00:00');
        $association = self::association();

        $location = new StorageLocation($association, ' Hangar ');
        self::assertSame($association, $location->association);
        self::assertSame('Hangar', $location->name);

        $clock->sleep(3600);
        $location->rename(' Voilerie ');
        self::assertSame('Voilerie', $location->name);
        self::assertEquals(new \DateTimeImmutable('2026-12-26 10:00:00'), $location->createdAt);
        self::assertEquals(new \DateTimeImmutable('2026-12-26 11:00:00'), $location->updatedAt);
    }

    public function testItRefusesAnEmptyName(): void
    {
        $this->expectExceptionObject(StorageLocationException::emptyName());

        new StorageLocation(self::association(), '  ');
    }

    public function testItRefusesANameThatIsTooLong(): void
    {
        $location = new StorageLocation(self::association(), str_repeat('é', StorageLocation::NAME_MAX_LENGTH));

        $this->expectExceptionObject(StorageLocationException::nameTooLong(StorageLocation::NAME_MAX_LENGTH));

        $location->rename(str_repeat('é', StorageLocation::NAME_MAX_LENGTH + 1));
    }

    private static function association(): Association
    {
        $slugGenerator = self::createStub(SlugGenerator::class);
        $slugGenerator->method('generate')->willReturn(new Slug('club-de-voile'));

        return Association::register('Club de voile', $slugGenerator);
    }
}
