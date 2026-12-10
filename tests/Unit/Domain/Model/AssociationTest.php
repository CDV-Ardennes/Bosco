<?php
declare(strict_types=1);

namespace App\Tests\Unit\Domain\Model;

use App\Domain\Exception\AssociationException;
use App\Domain\Model\Association;
use App\Domain\ValueObject\Host;
use App\Domain\ValueObject\Rna;
use App\Domain\ValueObject\Siret;
use App\Tests\Double\StubSlugGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

#[CoversClass(Association::class)]
final class AssociationTest extends TestCase
{
    use ClockSensitiveTrait;

    public function testItIsRegisteredWithASlugGeneratedFromItsName(): void
    {
        $slugGenerator = new StubSlugGenerator('club-de-voile');

        $association = Association::register('  Club de voile  ', $slugGenerator);

        self::assertSame('Club de voile', $association->name);
        self::assertSame('club-de-voile', $association->slug->value);
        self::assertSame(['Club de voile'], $slugGenerator->names);
    }

    public function testItIsRegisteredWithoutOptionalIdentifiersAndHost(): void
    {
        $association = Association::register('Club', new StubSlugGenerator());

        self::assertNull($association->rna);
        self::assertNull($association->siret);
        self::assertNull($association->host);
    }

    public function testItCanHaveBothAnRnaAndASiret(): void
    {
        $association = Association::register(
            'Club',
            new StubSlugGenerator(),
            new Rna('W751234567'),
            new Siret('73282932000074'),
            new Host('club.fr'),
        );

        self::assertSame('W751234567', $association->rna?->value);
        self::assertSame('73282932000074', $association->siret?->value);
        self::assertSame('club.fr', $association->host?->value);
    }

    public function testEachAssociationGetsADistinctIdentity(): void
    {
        $first = Association::register('Club', new StubSlugGenerator());
        $second = Association::register('Club', new StubSlugGenerator());

        self::assertNotEquals((string) $first->id, (string) $second->id);
    }

    #[TestWith([''])]
    #[TestWith(['   '])]
    public function testItRejectsAnEmptyName(string $name): void
    {
        $this->expectException(AssociationException::class);

        Association::register($name, new StubSlugGenerator());
    }

    public function testItIsTimestampedOnRegistration(): void
    {
        self::mockTime('2026-12-10 10:00:00');

        $association = Association::register('Club', new StubSlugGenerator());

        self::assertEquals(new \DateTimeImmutable('2026-12-10 10:00:00'), $association->createdAt);
        self::assertEquals(new \DateTimeImmutable('2026-12-10 10:00:00'), $association->updatedAt);
    }

    public function testRenamingKeepsTheSlugAndUpdatesTheTimestamp(): void
    {
        $clock = self::mockTime('2026-12-10 10:00:00');
        $association = Association::register('Club', new StubSlugGenerator('club'));
        $clock->sleep(3600);

        $association->rename('Club nautique');

        self::assertSame('Club nautique', $association->name);
        self::assertSame('club', $association->slug->value);
        self::assertEquals(new \DateTimeImmutable('2026-12-10 10:00:00'), $association->createdAt);
        self::assertEquals(new \DateTimeImmutable('2026-12-10 11:00:00'), $association->updatedAt);
    }

    public function testRenamingRejectsAnEmptyName(): void
    {
        $association = Association::register('Club', new StubSlugGenerator());

        $this->expectException(AssociationException::class);

        $association->rename(' ');
    }

    public function testItChangesItsLegalIdentifiers(): void
    {
        $clock = self::mockTime('2026-12-10 10:00:00');
        $association = Association::register('Club', new StubSlugGenerator(), new Rna('W751234567'));
        $clock->sleep(3600);

        $association->changeLegalIdentifiers(null, new Siret('73282932000074'));

        self::assertNull($association->rna);
        self::assertSame('73282932000074', $association->siret?->value);
        self::assertEquals(new \DateTimeImmutable('2026-12-10 11:00:00'), $association->updatedAt);
    }

    public function testItChangesItsHost(): void
    {
        $clock = self::mockTime('2026-12-10 10:00:00');
        $association = Association::register('Club', new StubSlugGenerator());
        $clock->sleep(3600);

        $association->changeHost(new Host('club.fr'));

        self::assertSame('club.fr', $association->host?->value);
        self::assertEquals(new \DateTimeImmutable('2026-12-10 11:00:00'), $association->updatedAt);

        $association->changeHost(null);

        self::assertNull($association->host);
    }
}
