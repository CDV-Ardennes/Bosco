<?php
declare(strict_types=1);

namespace App\Tests\Integration\Infrastructure\Repository;

use App\Domain\Exception\StorageLocationException;
use App\Domain\Model\StorageLocation;
use App\Domain\Repository\StorageLocationRepository;
use App\Infrastructure\DataFixtures\Factory\AssociationFactory;
use App\Infrastructure\DataFixtures\Factory\StorageLocationFactory;
use App\Infrastructure\Repository\DoctrineStorageLocationRepository;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

#[CoversClass(DoctrineStorageLocationRepository::class)]
final class DoctrineStorageLocationRepositoryTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private StorageLocationRepository $repository;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();
        $this->repository = self::getContainer()->get(StorageLocationRepository::class);
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testItListsTheLocationsOfOneAssociationSortedByName(): void
    {
        $association = AssociationFactory::createOne();
        foreach (['Voilerie', 'Hangar', 'Remorque'] as $name) {
            StorageLocationFactory::createOne(['association' => $association, 'name' => $name]);
        }
        StorageLocationFactory::createOne(['name' => 'Local']);

        self::assertSame(['Hangar', 'Remorque', 'Voilerie'], array_map(static fn (StorageLocation $location): string => $location->name, $this->repository->listByAssociation($association->id)));
    }

    public function testItComparesTheNamesWithoutRegardToCaseInOneAssociation(): void
    {
        $location = StorageLocationFactory::createOne(['name' => 'Étagère']);
        $associationId = $location->association->id;

        self::assertTrue($this->repository->nameExists($associationId, ' ÉTAGÈRE '));
        self::assertFalse($this->repository->nameExists($associationId, 'Hangar'));
        self::assertFalse($this->repository->nameExists($associationId, 'étagère', $location->id), 'The renamed location is left out.');
        self::assertFalse($this->repository->nameExists(AssociationFactory::createOne()->id, 'Étagère'));
    }

    public function testALocationOfAnotherAssociationIsNotFound(): void
    {
        $location = StorageLocationFactory::createOne();
        self::assertSame($location, $this->repository->get($location->association->id, $location->id));

        $this->expectException(StorageLocationException::class);

        $this->repository->get(AssociationFactory::createOne()->id, $location->id);
    }
}
