<?php
declare(strict_types=1);

namespace App\Infrastructure\Repository;

use App\Domain\Exception\EquipmentException;
use App\Domain\Model\Equipment;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\CategoryId;
use App\Domain\ValueObject\Id\EquipmentId;
use App\Infrastructure\Doctrine\Type\AssociationIdType;
use App\Infrastructure\Doctrine\Type\CategoryIdType;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Pagerfanta\Doctrine\ORM\QueryAdapter;
use Pagerfanta\Pagerfanta;
use Pagerfanta\PagerfantaInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

#[AsAlias(EquipmentRepository::class)]
final readonly class DoctrineEquipmentRepository implements EquipmentRepository
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function get(AssociationId $associationId, EquipmentId $id): Equipment
    {
        return $this->em->getRepository(Equipment::class)->findOneBy(['id' => $id, 'association' => $associationId])
            ?? throw EquipmentException::notFound($associationId, $id);
    }

    public function listByAssociation(AssociationId $associationId, ?CategoryId $categoryId = null): array
    {
        /** @var list<Equipment> $equipment */
        $equipment = $this->listQuery($associationId, $categoryId)->getQuery()->getResult();

        return $equipment;
    }

    public function paginateByAssociation(AssociationId $associationId, ?CategoryId $categoryId, int $page, int $maxPerPage): PagerfantaInterface
    {
        // The join is many-to-one: a row is one equipment, so the adapter can skip the query that fetches the ids first.
        /** @var QueryAdapter<Equipment> $adapter */
        $adapter = new QueryAdapter($this->listQuery($associationId, $categoryId), fetchJoinCollection: false);

        $pager = new Pagerfanta($adapter);
        $pager->setMaxPerPage($maxPerPage);
        $pager->setCurrentPage($page);

        return $pager;
    }

    private function listQuery(AssociationId $associationId, ?CategoryId $categoryId): QueryBuilder
    {
        $query = $this->em->createQueryBuilder()
            ->select('e', 'c')
            ->from(Equipment::class, 'e')
            ->join('e.category', 'c')
            ->where('e.association = :association')
            ->setParameter('association', $associationId, AssociationIdType::NAME)
            ->orderBy('e.name')
            ->addOrderBy('e.id');

        if (null !== $categoryId) {
            $query->andWhere('e.category = :category')->setParameter('category', $categoryId, CategoryIdType::NAME);
        }

        return $query;
    }

    public function existsInCategory(AssociationId $associationId, CategoryId $categoryId): bool
    {
        $result = $this->em->createQueryBuilder()
            ->select('1')
            ->from(Equipment::class, 'e')
            ->where('e.association = :association')
            ->andWhere('e.category = :category')
            ->setParameter('association', $associationId, AssociationIdType::NAME)
            ->setParameter('category', $categoryId, CategoryIdType::NAME)
            ->setMaxResults(1)
            ->getQuery()
            ->getScalarResult();

        return [] !== $result;
    }

    public function save(Equipment $equipment): void
    {
        $this->em->persist($equipment);
        $this->em->flush();
    }

    public function remove(Equipment $equipment): void
    {
        $this->em->remove($equipment);
        $this->em->flush();
    }
}
