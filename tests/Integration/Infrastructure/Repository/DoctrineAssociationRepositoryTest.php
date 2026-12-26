<?php
declare(strict_types=1);

namespace App\Tests\Integration\Infrastructure\Repository;

use App\Domain\Exception\AssociationException;
use App\Domain\Model\Association;
use App\Domain\Repository\AssociationRepository;
use App\Domain\Service\SlugGenerator;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Rna;
use App\Domain\ValueObject\Siret;
use App\Domain\ValueObject\Slug;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class DoctrineAssociationRepositoryTest extends KernelTestCase
{
    use ClockSensitiveTrait;

    private AssociationRepository $repository;
    private SlugGenerator $slugGenerator;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->repository = self::getContainer()->get(AssociationRepository::class);
        $this->slugGenerator = self::getContainer()->get(SlugGenerator::class);
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testItRoundTripsAnAssociation(): void
    {
        // The columns store whole seconds.
        self::mockTime('2026-12-10 10:00:00');
        $association = Association::register(
            'Club de voile',
            $this->slugGenerator,
            new Rna('W751234567'),
            new Siret('73282932000074'),
        );
        $this->repository->save($association);
        $this->em->clear();

        $loaded = $this->repository->get(new AssociationId((string) $association->id));

        self::assertNotSame($association, $loaded);
        self::assertEquals($association->id, $loaded->id);
        self::assertSame('Club de voile', $loaded->name);
        self::assertSame('club-de-voile', $loaded->slug->value);
        self::assertSame('W751234567', $loaded->rna?->value);
        self::assertSame('73282932000074', $loaded->siret?->value);
        self::assertEquals($association->createdAt, $loaded->createdAt);
        self::assertEquals($association->updatedAt, $loaded->updatedAt);
    }

    public function testAnUnknownAssociationIsNotFound(): void
    {
        $this->expectException(AssociationException::class);

        $this->repository->get(AssociationId::create());
    }

    public function testItFindsAnAssociationBySlug(): void
    {
        $association = Association::register('Club de voile', $this->slugGenerator);
        $this->repository->save($association);

        self::assertSame($association, $this->repository->getBySlug(new Slug('club-de-voile')));
        self::assertTrue($this->repository->slugExists(new Slug('club-de-voile')));
        self::assertFalse($this->repository->slugExists(new Slug('club-de-tennis')));

        $this->expectException(AssociationException::class);

        $this->repository->getBySlug(new Slug('club-de-tennis'));
    }

    public function testTheSlugGeneratorAddsASuffixForASecondAssociationWithTheSameName(): void
    {
        $this->repository->save(Association::register('Club de voile', $this->slugGenerator));
        $second = Association::register('Club de voile', $this->slugGenerator);
        $this->repository->save($second);

        self::assertSame('club-de-voile-2', $second->slug->value);
    }

    public function testItListsEveryAssociationByName(): void
    {
        foreach (['Union sportive de Sedan', 'Club de voile', 'Aviron ardennais'] as $name) {
            $this->repository->save(Association::register($name, $this->slugGenerator));
        }

        self::assertSame(
            ['Aviron ardennais', 'Club de voile', 'Union sportive de Sedan'],
            array_map(static fn (Association $association): string => $association->name, $this->repository->listAll()),
        );
    }

    public function testTheSlugIsUniqueInTheDatabase(): void
    {
        $this->repository->save(Association::register('Club', self::stubSlugGenerator('club')));

        $this->expectException(UniqueConstraintViolationException::class);

        $this->repository->save(Association::register('Club', self::stubSlugGenerator('club')));
    }

    public function testTheSiretIsUniqueInTheDatabase(): void
    {
        $siret = new Siret('73282932000074');
        $this->repository->save(Association::register('Club', $this->slugGenerator, siret: $siret));

        $this->expectException(UniqueConstraintViolationException::class);

        $this->repository->save(Association::register('Other club', $this->slugGenerator, siret: $siret));
    }

    public function testItFindsTheUsedRnaAndSiret(): void
    {
        $association = Association::register('Club', $this->slugGenerator, new Rna('W751234567'), new Siret('73282932000074'));
        $this->repository->save($association);

        self::assertTrue($this->repository->rnaExists(new Rna('W751234567')));
        self::assertTrue($this->repository->rnaExists(new Rna('W751234567'), AssociationId::create()));
        self::assertFalse($this->repository->rnaExists(new Rna('W751234567'), $association->id), 'The edited association keeps its number.');
        self::assertFalse($this->repository->rnaExists(new Rna('W081234567')));
        self::assertTrue($this->repository->siretExists(new Siret('73282932000074')));
        self::assertFalse($this->repository->siretExists(new Siret('73282932000074'), $association->id));
    }

    public function testItRoundTripsTheDeactivationDate(): void
    {
        $association = Association::register('Club', $this->slugGenerator);
        $association->deactivate();
        $this->repository->save($association);
        $this->em->clear();

        self::assertFalse($this->repository->get($association->id)->isActive());
    }

    private static function stubSlugGenerator(string $slug = 'stub'): SlugGenerator
    {
        $slugGenerator = self::createStub(SlugGenerator::class);
        $slugGenerator->method('generate')->willReturn(new Slug($slug));

        return $slugGenerator;
    }
}
