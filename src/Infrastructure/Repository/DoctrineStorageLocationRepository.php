<?php
declare(strict_types=1);

namespace App\Infrastructure\Repository;

use App\Domain\Exception\StorageLocationException;
use App\Domain\Model\StorageLocation;
use App\Domain\Repository\StorageLocationRepository;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\StorageLocationId;
use App\Infrastructure\Doctrine\Type\AssociationIdType;
use App\Infrastructure\Doctrine\Type\StorageLocationIdType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

#[AsAlias(StorageLocationRepository::class)]
final readonly class DoctrineStorageLocationRepository implements StorageLocationRepository
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function get(AssociationId $associationId, StorageLocationId $id): StorageLocation
    {
        return $this->em->getRepository(StorageLocation::class)->findOneBy(['id' => $id, 'association' => $associationId])
            ?? throw StorageLocationException::notFound($associationId, $id);
    }

    public function listByAssociation(AssociationId $associationId): array
    {
        return $this->em->getRepository(StorageLocation::class)->findBy(['association' => $associationId], ['name' => 'ASC']);
    }

    public function nameExists(AssociationId $associationId, string $name, ?StorageLocationId $except = null): bool
    {
        $query = $this->em->createQueryBuilder()
            ->select('1')
            ->from(StorageLocation::class, 'l')
            ->where('l.association = :association')
            ->andWhere('LOWER(l.name) = :name')
            ->setParameter('association', $associationId, AssociationIdType::NAME)
            ->setParameter('name', mb_strtolower(trim($name)))
            ->setMaxResults(1);

        if (null !== $except) {
            $query->andWhere('l.id <> :except')->setParameter('except', $except, StorageLocationIdType::NAME);
        }

        return [] !== $query->getQuery()->getScalarResult();
    }

    public function countEquipment(AssociationId $associationId): array
    {
        // UNION removes the duplicates: an equipment and its units in the same location count once.
        /** @var array<string, int> $counts */
        $counts = $this->em->getConnection()->fetchAllKeyValue(
            <<<'SQL'
                SELECT stored.storage_location_id, COUNT(*)
                FROM (
                    SELECT e.storage_location_id, e.id
                    FROM equipment e
                    WHERE e.association_id = :association AND e.storage_location_id IS NOT NULL
                    UNION
                    SELECT u.storage_location_id, u.equipment_id
                    FROM equipment_unit u
                    JOIN equipment e ON e.id = u.equipment_id
                    WHERE e.association_id = :association AND u.storage_location_id IS NOT NULL
                ) stored
                GROUP BY stored.storage_location_id
                SQL,
            ['association' => $associationId],
            ['association' => AssociationIdType::NAME],
        );

        return $counts;
    }

    public function save(StorageLocation $location): void
    {
        $this->em->persist($location);
        $this->em->flush();
    }

    public function remove(StorageLocation $location): void
    {
        $this->em->remove($location);
        $this->em->flush();
    }
}
