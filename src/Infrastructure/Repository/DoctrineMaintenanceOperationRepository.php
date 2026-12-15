<?php
declare(strict_types=1);

namespace App\Infrastructure\Repository;

use App\Domain\Exception\MaintenanceException;
use App\Domain\Model\EquipmentState;
use App\Domain\Model\MaintenanceOperation;
use App\Domain\Repository\MaintenanceOperationRepository;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\EquipmentId;
use App\Domain\ValueObject\Id\EquipmentUnitId;
use App\Domain\ValueObject\Id\MaintenanceOperationId;
use App\Infrastructure\Doctrine\Type\AssociationIdType;
use App\Infrastructure\Doctrine\Type\EquipmentIdType;
use App\Infrastructure\Doctrine\Type\EquipmentUnitIdType;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

#[AsAlias(MaintenanceOperationRepository::class)]
final readonly class DoctrineMaintenanceOperationRepository implements MaintenanceOperationRepository
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function get(AssociationId $associationId, MaintenanceOperationId $id): MaintenanceOperation
    {
        return $this->em->getRepository(MaintenanceOperation::class)->findOneBy(['id' => $id, 'association' => $associationId])
            ?? throw MaintenanceException::operationNotFound($associationId, $id);
    }

    public function listPlanned(AssociationId $associationId, ?EquipmentId $equipmentId = null): array
    {
        $query = $this->plannedQuery($associationId);
        if (null !== $equipmentId) {
            $query->andWhere('o.equipment = :equipment')->setParameter('equipment', $equipmentId, EquipmentIdType::NAME);
        }

        return $this->result($query);
    }

    public function listPlannedForItem(AssociationId $associationId, EquipmentId $equipmentId, ?EquipmentUnitId $unitId): array
    {
        $query = $this->plannedQuery($associationId)
            ->andWhere('o.equipment = :equipment')
            ->setParameter('equipment', $equipmentId, EquipmentIdType::NAME);
        if (null === $unitId) {
            $query->andWhere('o.unit IS NULL');
        } else {
            $query->andWhere('o.unit = :unit')->setParameter('unit', $unitId, EquipmentUnitIdType::NAME);
        }

        return $this->result($query);
    }

    public function listNextPlanned(AssociationId $associationId, int $limit): array
    {
        return $this->result($this->withoutDecommissioned($this->plannedQuery($associationId))->setMaxResults($limit));
    }

    public function listLatestDone(AssociationId $associationId, int $limit): array
    {
        $query = $this->query($associationId)
            ->addSelect('m', 'p')
            ->join('o.maintenance', 'm')
            ->leftJoin('m.performer', 'p')
            ->orderBy('o.date', 'DESC')
            ->addOrderBy('o.id', 'DESC')
            ->setMaxResults($limit);

        return $this->result($this->withoutDecommissioned($query));
    }

    public function listNames(AssociationId $associationId): array
    {
        /** @var list<string> $names */
        $names = $this->em->createQueryBuilder()
            ->select('DISTINCT o.name')
            ->from(MaintenanceOperation::class, 'o')
            ->where('o.association = :association')
            ->setParameter('association', $associationId, AssociationIdType::NAME)
            ->orderBy('o.name')
            ->getQuery()
            ->getSingleColumnResult();

        return $names;
    }

    public function save(MaintenanceOperation $operation): void
    {
        $this->em->persist($operation);
        $this->em->flush();
    }

    public function remove(MaintenanceOperation $operation): void
    {
        $this->em->remove($operation);
        $this->em->flush();
    }

    private function query(AssociationId $associationId): QueryBuilder
    {
        return $this->em->createQueryBuilder()
            ->select('o', 'e', 'u')
            ->from(MaintenanceOperation::class, 'o')
            ->join('o.equipment', 'e')
            ->leftJoin('o.unit', 'u')
            ->where('o.association = :association')
            ->setParameter('association', $associationId, AssociationIdType::NAME);
    }

    private function plannedQuery(AssociationId $associationId): QueryBuilder
    {
        return $this->query($associationId)
            ->andWhere('o.maintenance IS NULL')
            ->orderBy('o.date')
            ->addOrderBy('o.id');
    }

    private function withoutDecommissioned(QueryBuilder $query): QueryBuilder
    {
        // A pooled equipment has no state: its units have one.
        return $query
            ->andWhere('e.state IS NULL OR e.state <> :decommissioned')
            ->andWhere('u.id IS NULL OR u.state <> :decommissioned')
            ->setParameter('decommissioned', EquipmentState::Decommissioned->value);
    }

    /**
     * @return list<MaintenanceOperation>
     */
    private function result(QueryBuilder $query): array
    {
        /** @var list<MaintenanceOperation> $operations */
        $operations = $query->getQuery()->getResult();

        return $operations;
    }
}
