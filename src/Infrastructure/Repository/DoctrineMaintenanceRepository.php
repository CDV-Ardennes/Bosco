<?php
declare(strict_types=1);

namespace App\Infrastructure\Repository;

use App\Domain\Exception\MaintenanceException;
use App\Domain\Model\EquipmentState;
use App\Domain\Model\Maintenance;
use App\Domain\Repository\MaintenanceRepository;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\EquipmentId;
use App\Domain\ValueObject\Id\MaintenanceId;
use App\Infrastructure\Doctrine\Type\AssociationIdType;
use App\Infrastructure\Doctrine\Type\EquipmentIdType;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Pagerfanta\Doctrine\ORM\QueryAdapter;
use Pagerfanta\Pagerfanta;
use Pagerfanta\PagerfantaInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

#[AsAlias(MaintenanceRepository::class)]
final readonly class DoctrineMaintenanceRepository implements MaintenanceRepository
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function get(AssociationId $associationId, MaintenanceId $id): Maintenance
    {
        return $this->em->getRepository(Maintenance::class)->findOneBy(['id' => $id, 'association' => $associationId])
            ?? throw MaintenanceException::notFound($associationId, $id);
    }

    public function listByEquipment(AssociationId $associationId, EquipmentId $equipmentId): array
    {
        /** @var list<Maintenance> $maintenances */
        $maintenances = $this->listQuery($associationId, $equipmentId)->getQuery()->getResult();

        return $maintenances;
    }

    public function listLatestByEquipment(AssociationId $associationId, int $perEquipment): array
    {
        // DQL has no window function: the ids come from SQL, then DQL loads the maintenances with their operations.
        $ids = $this->em->getConnection()->fetchFirstColumn(
            <<<'SQL'
                SELECT id FROM (
                    SELECT m.id, ROW_NUMBER() OVER (PARTITION BY m.equipment_id ORDER BY m.date DESC, m.id DESC) AS position
                    FROM maintenance m
                    JOIN equipment e ON e.id = m.equipment_id
                    LEFT JOIN equipment_unit u ON u.id = m.equipment_unit_id
                    WHERE m.association_id = :association
                        AND (e.state IS NULL OR e.state <> :decommissioned)
                        AND (u.id IS NULL OR u.state <> :decommissioned)
                ) ranked
                WHERE position <= :limit
                SQL,
            [
                'association' => (string) $associationId,
                'decommissioned' => EquipmentState::Decommissioned->value,
                'limit' => $perEquipment,
            ],
        );
        if ([] === $ids) {
            return [];
        }

        /** @var list<Maintenance> $maintenances */
        $maintenances = $this->listQuery($associationId, null)
            ->andWhere('m.id IN (:ids)')
            ->setParameter('ids', $ids, ArrayParameterType::STRING)
            ->getQuery()
            ->getResult();

        return $maintenances;
    }

    public function paginate(AssociationId $associationId, ?EquipmentId $equipmentId, int $page, int $maxPerPage): PagerfantaInterface
    {
        // The operations are a joined collection: the adapter fetches the ids of the page first.
        /** @var QueryAdapter<Maintenance> $adapter */
        $adapter = new QueryAdapter($this->listQuery($associationId, $equipmentId));

        $pager = new Pagerfanta($adapter);
        $pager->setMaxPerPage($maxPerPage);
        $pager->setCurrentPage($page);

        return $pager;
    }

    public function save(Maintenance $maintenance): void
    {
        $this->em->persist($maintenance);
        $this->em->flush();
    }

    public function remove(Maintenance $maintenance): void
    {
        $this->em->remove($maintenance);
        $this->em->flush();
    }

    private function listQuery(AssociationId $associationId, ?EquipmentId $equipmentId): QueryBuilder
    {
        $query = $this->em->createQueryBuilder()
            ->select('m', 'e', 'u', 'p', 'o')
            ->from(Maintenance::class, 'm')
            ->join('m.equipment', 'e')
            ->leftJoin('m.unit', 'u')
            ->leftJoin('m.performer', 'p')
            ->join('m.operations', 'o')
            ->where('m.association = :association')
            ->setParameter('association', $associationId, AssociationIdType::NAME)
            ->orderBy('m.date', 'DESC')
            ->addOrderBy('m.id', 'DESC')
            ->addOrderBy('o.id');

        if (null !== $equipmentId) {
            $query->andWhere('m.equipment = :equipment')->setParameter('equipment', $equipmentId, EquipmentIdType::NAME);
        }

        return $query;
    }
}
