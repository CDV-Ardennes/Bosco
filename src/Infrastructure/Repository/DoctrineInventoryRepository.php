<?php
declare(strict_types=1);

namespace App\Infrastructure\Repository;

use App\Domain\Exception\InventoryException;
use App\Domain\Model\Inventory;
use App\Domain\Model\InventoryStatus;
use App\Domain\Repository\InventoryRepository;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\EquipmentId;
use App\Domain\ValueObject\Id\InventoryId;
use App\Infrastructure\Doctrine\Type\AssociationIdType;
use App\Infrastructure\Doctrine\Type\EquipmentIdType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

#[AsAlias(InventoryRepository::class)]
final readonly class DoctrineInventoryRepository implements InventoryRepository
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function get(AssociationId $associationId, InventoryId $id): Inventory
    {
        return $this->em->getRepository(Inventory::class)->findOneBy(['id' => $id, 'association' => $associationId])
            ?? throw InventoryException::notFound($associationId, $id);
    }

    public function findInProgress(AssociationId $associationId, EquipmentId $equipmentId): ?Inventory
    {
        return $this->em->getRepository(Inventory::class)->findOneBy([
            'association' => $associationId,
            'equipment' => $equipmentId,
            'status' => InventoryStatus::InProgress,
        ]);
    }

    public function listInProgressByAssociation(AssociationId $associationId): array
    {
        /** @var list<Inventory> $inventories */
        $inventories = $this->em->createQueryBuilder()
            ->select('i', 'e', 'c', 'u', 's')
            ->from(Inventory::class, 'i')
            ->join('i.equipment', 'e')
            ->join('e.category', 'c')
            ->leftJoin('e.units', 'u')
            ->leftJoin('i.sheets', 's')
            ->where('i.association = :association')
            ->andWhere('i.status = :status')
            ->setParameter('association', $associationId, AssociationIdType::NAME)
            ->setParameter('status', InventoryStatus::InProgress)
            ->orderBy('i.startedAt', 'ASC')
            ->addOrderBy('i.id', 'ASC')
            ->getQuery()
            ->getResult();

        return $inventories;
    }

    public function listByEquipment(AssociationId $associationId, EquipmentId $equipmentId): array
    {
        /** @var list<Inventory> $inventories */
        $inventories = $this->em->createQueryBuilder()
            ->select('i')
            ->from(Inventory::class, 'i')
            ->where('i.association = :association')
            ->andWhere('i.equipment = :equipment')
            ->setParameter('association', $associationId, AssociationIdType::NAME)
            ->setParameter('equipment', $equipmentId, EquipmentIdType::NAME)
            ->orderBy('i.startedAt', 'DESC')
            ->addOrderBy('i.id', 'DESC')
            ->getQuery()
            ->getResult();

        return $inventories;
    }

    public function save(Inventory $inventory): void
    {
        $this->em->persist($inventory);
        $this->em->flush();
    }
}
