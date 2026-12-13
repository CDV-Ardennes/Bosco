<?php
declare(strict_types=1);

namespace App\Tests\Unit\Domain\Model;

use App\Domain\Event\DomainEvent;
use App\Domain\Event\RecordsEvents;
use App\Domain\Exception\AssociationException;
use App\Domain\Model\Association;
use App\Domain\Service\SlugGenerator;
use App\Domain\ValueObject\Host;
use App\Domain\ValueObject\Rna;
use App\Domain\ValueObject\Siret;
use App\Domain\ValueObject\Slug;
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
        $slugGenerator = $this->createMock(SlugGenerator::class);
        $slugGenerator->expects($this->once())
            ->method('generate')
            ->with('Club de voile')
            ->willReturn(new Slug('club-de-voile'));

        $association = Association::register('  Club de voile  ', $slugGenerator);

        self::assertSame('Club de voile', $association->name);
        self::assertSame('club-de-voile', $association->slug->value);
    }

    public function testItIsRegisteredWithoutOptionalIdentifiersAndHost(): void
    {
        $association = Association::register('Club', self::slugGenerator());

        self::assertNull($association->rna);
        self::assertNull($association->siret);
        self::assertNull($association->host);
    }

    public function testItCanHaveBothAnRnaAndASiret(): void
    {
        $association = Association::register(
            'Club',
            self::slugGenerator(),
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
        $first = Association::register('Club', self::slugGenerator());
        $second = Association::register('Club', self::slugGenerator());

        self::assertNotEquals((string) $first->id, (string) $second->id);
    }

    #[TestWith([''])]
    #[TestWith(['   '])]
    public function testItRejectsAnEmptyName(string $name): void
    {
        $this->expectException(AssociationException::class);

        Association::register($name, self::slugGenerator());
    }

    public function testItIsTimestampedOnRegistration(): void
    {
        self::mockTime('2026-12-10 10:00:00');

        $association = Association::register('Club', self::slugGenerator());

        self::assertEquals(new \DateTimeImmutable('2026-12-10 10:00:00'), $association->createdAt);
        self::assertEquals(new \DateTimeImmutable('2026-12-10 10:00:00'), $association->updatedAt);
    }

    public function testRenamingKeepsTheSlugAndUpdatesTheTimestamp(): void
    {
        $clock = self::mockTime('2026-12-10 10:00:00');
        $association = Association::register('Club', self::slugGenerator('club'));
        $clock->sleep(3600);

        $association->rename('Club nautique');

        self::assertSame('Club nautique', $association->name);
        self::assertSame('club', $association->slug->value);
        self::assertEquals(new \DateTimeImmutable('2026-12-10 10:00:00'), $association->createdAt);
        self::assertEquals(new \DateTimeImmutable('2026-12-10 11:00:00'), $association->updatedAt);
    }

    public function testRenamingRejectsAnEmptyName(): void
    {
        $association = Association::register('Club', self::slugGenerator());

        $this->expectException(AssociationException::class);

        $association->rename(' ');
    }

    public function testItChangesItsLegalIdentifiers(): void
    {
        $clock = self::mockTime('2026-12-10 10:00:00');
        $association = Association::register('Club', self::slugGenerator(), new Rna('W751234567'));
        $clock->sleep(3600);

        $association->changeLegalIdentifiers(null, new Siret('73282932000074'));

        self::assertNull($association->rna);
        self::assertSame('73282932000074', $association->siret?->value);
        self::assertEquals(new \DateTimeImmutable('2026-12-10 11:00:00'), $association->updatedAt);
    }

    public function testItChangesItsHost(): void
    {
        $clock = self::mockTime('2026-12-10 10:00:00');
        $association = Association::register('Club', self::slugGenerator());
        $clock->sleep(3600);

        $association->changeHost(new Host('club.fr'));

        self::assertSame('club.fr', $association->host?->value);
        self::assertEquals(new \DateTimeImmutable('2026-12-10 11:00:00'), $association->updatedAt);

        $association->changeHost(null);

        self::assertNull($association->host);
    }

    private static function slugGenerator(string $slug = 'stub'): SlugGenerator
    {
        $slugGenerator = self::createStub(SlugGenerator::class);
        $slugGenerator->method('generate')->willReturn(new Slug($slug));

        return $slugGenerator;
    }

    public function testItRecordsItsRegistration(): void
    {
        $association = Association::register('Club', self::slugGenerator('club'), new Rna('W751234567'));
        $events = $association->releaseEvents();

        self::assertSame($association, $events[0]->association());
        self::assertSame('association', $events[0]->targetType());
        self::assertSame(
            [['association.registered', (string) $association->id, ['name' => 'Club', 'slug' => 'club', 'rna' => 'W751234567', 'siret' => null, 'host' => null]]],
            array_map(static fn (DomainEvent $event): array => [$event->action(), $event->targetId(), $event->changes()], $events),
        );
        self::assertSame([], $association->releaseEvents());
    }

    public function testItRecordsEachChange(): void
    {
        $association = Association::register('Club', self::slugGenerator());
        $association->releaseEvents();

        $association->rename('Club de voile');
        $association->changeLegalIdentifiers(null, new Siret('73282932000074'));
        $association->changeHost(new Host('voile.example.com'));

        $id = (string) $association->id;
        self::assertSame(
            [
                ['association.renamed', $id, ['name' => 'Club de voile']],
                ['association.legal_identifiers_changed', $id, ['rna' => null, 'siret' => '73282932000074']],
                ['association.host_changed', $id, ['host' => 'voile.example.com']],
            ],
            self::released($association),
        );
    }

    public function testItRecordsNothingWhenAValueDoesNotChange(): void
    {
        $association = Association::register(' Club ', self::slugGenerator(), new Rna('W751234567'), host: new Host('club.example.com'));
        $association->releaseEvents();

        $association->rename('Club');
        $association->changeLegalIdentifiers(new Rna('w751234567'), null);
        $association->changeHost(new Host('CLUB.example.com'));

        self::assertSame([], $association->releaseEvents());
    }

    /**
     * @return list<array{string, string, array<string, mixed>}> action, target id and changes of each released event
     */
    private static function released(RecordsEvents $aggregate): array
    {
        return array_map(
            static fn (DomainEvent $event): array => [$event->action(), $event->targetId(), $event->changes()],
            $aggregate->releaseEvents(),
        );
    }
}
