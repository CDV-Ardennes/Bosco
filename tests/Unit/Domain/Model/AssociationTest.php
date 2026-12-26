<?php
declare(strict_types=1);

namespace App\Tests\Unit\Domain\Model;

use App\Domain\Exception\AssociationException;
use App\Domain\Model\Association;
use App\Domain\Service\SlugGenerator;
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

    public function testItIsRegisteredWithoutOptionalIdentifiers(): void
    {
        $association = Association::register('Club', self::slugGenerator());

        self::assertNull($association->rna);
        self::assertNull($association->siret);
    }

    public function testItCanHaveBothAnRnaAndASiret(): void
    {
        $association = Association::register(
            'Club',
            self::slugGenerator(),
            new Rna('W751234567'),
            new Siret('73282932000074'),
        );

        self::assertSame('W751234567', $association->rna?->value);
        self::assertSame('73282932000074', $association->siret?->value);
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

    public function testItHasNoChatbotTokensByDefault(): void
    {
        $association = Association::register('Club', self::slugGenerator());

        self::assertSame(0, $association->chatTokenQuota);
        self::assertSame(0, $association->chatTokenLimit());
    }

    public function testASuperAdminRaisesTheChatbotQuota(): void
    {
        $clock = self::mockTime('2026-12-10 10:00:00');
        $association = Association::register('Club', self::slugGenerator());
        $clock->sleep(3600);

        $association->changeChatTokenQuota(3);

        self::assertSame(3, $association->chatTokenQuota);
        self::assertSame(3_000_000, $association->chatTokenLimit());
        self::assertEquals(new \DateTimeImmutable('2026-12-10 11:00:00'), $association->updatedAt);
    }

    public function testTheChatbotQuotaCannotBeNegative(): void
    {
        $association = Association::register('Club', self::slugGenerator());

        $this->expectException(AssociationException::class);

        $association->changeChatTokenQuota(-1);
    }

    public function testATypedSlugReplacesTheGeneratedOne(): void
    {
        $slugGenerator = $this->createMock(SlugGenerator::class);
        $slugGenerator->expects($this->never())->method('generate');

        self::assertSame('cvvf', Association::register('Club de voile', $slugGenerator, slug: new Slug('cvvf'))->slug->value);
    }

    public function testItIsDeactivatedThenReactivated(): void
    {
        $clock = self::mockTime('2026-12-26 10:00:00');
        $association = Association::register('Club', self::slugGenerator());
        self::assertTrue($association->isActive());

        $clock->sleep(60);
        $association->deactivate();
        self::assertFalse($association->isActive());
        self::assertEquals(new \DateTimeImmutable('2026-12-26 10:01:00'), $association->deactivatedAt);
        self::assertEquals($association->deactivatedAt, $association->updatedAt);

        $clock->sleep(60);
        $association->deactivate();
        self::assertEquals(new \DateTimeImmutable('2026-12-26 10:01:00'), $association->deactivatedAt, 'A second deactivation keeps the first date.');

        $association->reactivate();
        self::assertTrue($association->isActive());
        self::assertNull($association->deactivatedAt);
    }

    private static function slugGenerator(string $slug = 'stub'): SlugGenerator
    {
        $slugGenerator = self::createStub(SlugGenerator::class);
        $slugGenerator->method('generate')->willReturn(new Slug($slug));

        return $slugGenerator;
    }
}
