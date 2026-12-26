<?php
declare(strict_types=1);

namespace App\Infrastructure\Repository;

use App\Domain\Exception\EquipmentException;
use App\Domain\Model\Equipment;
use App\Domain\Model\EquipmentUnit;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\Repository\EquipmentSearch;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\CategoryId;
use App\Domain\ValueObject\Id\EquipmentId;
use App\Domain\ValueObject\Id\StorageLocationId;
use App\Domain\ValueObject\ShortCode;
use App\Infrastructure\Doctrine\Type\AssociationIdType;
use App\Infrastructure\Doctrine\Type\CategoryIdType;
use App\Infrastructure\Doctrine\Type\ShortCodeType;
use App\Infrastructure\Doctrine\Type\StorageLocationIdType;
use Doctrine\DBAL\ArrayParameterType;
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

    public function getByShortCode(ShortCode $shortCode): Equipment
    {
        /** @var Equipment|null $equipment */
        $equipment = $this->em->createQueryBuilder()
            ->select('e', 'a')
            ->from(Equipment::class, 'e')
            ->join('e.association', 'a')
            ->where('e.shortCode = :shortCode')
            ->setParameter('shortCode', $shortCode, ShortCodeType::NAME)
            ->getQuery()
            ->getOneOrNullResult();

        return $equipment ?? throw EquipmentException::shortCodeNotFound($shortCode);
    }

    public function getUnitByShortCode(ShortCode $shortCode): EquipmentUnit
    {
        /** @var EquipmentUnit|null $unit */
        $unit = $this->em->createQueryBuilder()
            ->select('u', 'e', 'a')
            ->from(EquipmentUnit::class, 'u')
            ->join('u.equipment', 'e')
            ->join('e.association', 'a')
            ->where('u.shortCode = :shortCode')
            ->setParameter('shortCode', $shortCode, ShortCodeType::NAME)
            ->getQuery()
            ->getOneOrNullResult();

        return $unit ?? throw EquipmentException::unitShortCodeNotFound($shortCode);
    }

    public function listByAssociation(AssociationId $associationId, ?CategoryId $categoryId = null): array
    {
        /** @var list<Equipment> $equipment */
        $equipment = $this->listQuery($associationId, new EquipmentSearch($categoryId))->getQuery()->getResult();

        return $equipment;
    }

    public function search(AssociationId $associationId, EquipmentSearch $search, int $page, int $maxPerPage): PagerfantaInterface
    {
        // The joins are many-to-one, and the units are filtered in subqueries: a row is one equipment, so the adapter can
        // skip the query that fetches the ids first.
        /** @var QueryAdapter<Equipment> $adapter */
        $adapter = new QueryAdapter($this->listQuery($associationId, $search), fetchJoinCollection: false);

        $pager = new Pagerfanta($adapter);
        $pager->setMaxPerPage($maxPerPage);
        $pager->setCurrentPage($page);

        return $pager;
    }

    private function listQuery(AssociationId $associationId, EquipmentSearch $search): QueryBuilder
    {
        $query = $this->em->createQueryBuilder()
            ->select('e', 'c', 'l')
            ->from(Equipment::class, 'e')
            ->join('e.category', 'c')
            ->leftJoin('e.storageLocation', 'l')
            ->where('e.association = :association')
            ->setParameter('association', $associationId, AssociationIdType::NAME)
            ->orderBy('e.name')
            ->addOrderBy('e.id');

        if (null !== $search->categoryId) {
            $query->andWhere('e.category = :category')->setParameter('category', $search->categoryId, CategoryIdType::NAME);
        }
        if (null !== $search->processingMode) {
            $query->andWhere('c.processingMode = :processingMode')->setParameter('processingMode', $search->processingMode->value);
        }
        if (null !== $search->state) {
            $query
                ->andWhere(\sprintf('e.state = :state OR EXISTS (SELECT 1 FROM %s su WHERE su.equipment = e AND su.state = :state)', EquipmentUnit::class))
                ->setParameter('state', $search->state->value);
        }
        if (null !== $search->storageLocationId) {
            $query
                ->andWhere(\sprintf('e.storageLocation = :storageLocation OR EXISTS (SELECT 1 FROM %s pu WHERE pu.equipment = e AND pu.storageLocation = :storageLocation)', EquipmentUnit::class))
                ->setParameter('storageLocation', $search->storageLocationId, StorageLocationIdType::NAME);
        }
        $text = trim($search->query ?? '');
        if ('' !== $text) {
            $query
                ->andWhere(\sprintf(
                    'LOWER(e.name) LIKE :text OR LOWER(e.internalReference) LIKE :text OR LOWER(e.serialNumber) LIKE :text OR LOWER(l.name) LIKE :text OR LOWER(e.locationDetail) LIKE :text OR LOWER(ATTRIBUTE_VALUES_TEXT(e.attributeValues)) LIKE :text OR EXISTS (SELECT 1 FROM %s lu LEFT JOIN lu.storageLocation ll WHERE lu.equipment = e AND (LOWER(lu.label) LIKE :text OR LOWER(ll.name) LIKE :text OR LOWER(lu.locationDetail) LIKE :text OR LOWER(ATTRIBUTE_VALUES_TEXT(lu.attributeValues)) LIKE :text))',
                    EquipmentUnit::class,
                ))
                ->setParameter('text', '%'.addcslashes(mb_strtolower($text), '%_\\').'%');
        }

        return $query;
    }

    public function listForValuation(AssociationId $associationId): array
    {
        /** @var list<Equipment> $equipment */
        $equipment = $this->em->createQueryBuilder()
            ->select('e', 'c', 'u', 'l', 'ul')
            ->from(Equipment::class, 'e')
            ->join('e.category', 'c')
            ->leftJoin('e.units', 'u')
            ->leftJoin('e.storageLocation', 'l')
            ->leftJoin('u.storageLocation', 'ul')
            ->where('e.association = :association')
            ->setParameter('association', $associationId, AssociationIdType::NAME)
            ->orderBy('c.name')
            ->addOrderBy('c.id')
            ->addOrderBy('e.name')
            ->addOrderBy('e.id')
            ->getQuery()
            ->getResult();

        return $equipment;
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

    public function countItemsInStorageLocation(AssociationId $associationId, StorageLocationId $storageLocationId): int
    {
        $count = 0;
        foreach ([[Equipment::class, 'i.association'], [EquipmentUnit::class, 'e.association']] as [$class, $association]) {
            $query = $this->em->createQueryBuilder()
                ->select('COUNT(i.id)')
                ->from($class, 'i')
                ->where($association.' = :association')
                ->andWhere('i.storageLocation = :storageLocation')
                ->setParameter('association', $associationId, AssociationIdType::NAME)
                ->setParameter('storageLocation', $storageLocationId, StorageLocationIdType::NAME);
            if (EquipmentUnit::class === $class) {
                $query->join('i.equipment', 'e');
            }
            $count += (int) $query->getQuery()->getSingleScalarResult();
        }

        return $count;
    }

    public function save(Equipment $equipment): void
    {
        $this->em->persist($equipment);
        $unitOfWork = $this->em->getUnitOfWork();
        if ($unitOfWork->isScheduledForInsert($equipment)) {
            $this->drawFreeShortCodes('equipment', [$equipment]);
        }
        $this->drawFreeShortCodes('equipment_unit', array_values(array_filter($equipment->units(), $unitOfWork->isScheduledForInsert(...))));
        $this->em->flush();
    }

    public function remove(Equipment $equipment): void
    {
        $this->em->remove($equipment);
        $this->em->flush();
    }

    /**
     * Draws a new short code for each new equipment or unit whose code is already taken in the table, by a saved row or
     * by another new item, until every code is free. The unique index would otherwise reject the insert (ADR 0029).
     *
     * @param 'equipment'|'equipment_unit'  $table
     * @param list<Equipment|EquipmentUnit> $pending
     */
    private function drawFreeShortCodes(string $table, array $pending): void
    {
        $accepted = [];

        while ([] !== $pending) {
            /** @var list<string> $takenCodes */
            $takenCodes = $this->em->getConnection()->fetchFirstColumn(
                \sprintf('SELECT short_code FROM %s WHERE short_code IN (?)', $table),
                [array_map(static fn (Equipment|EquipmentUnit $item): string => $item->shortCode->value, $pending)],
                [ArrayParameterType::STRING],
            );
            $taken = array_flip($takenCodes);

            $colliding = [];
            foreach ($pending as $item) {
                $code = $item->shortCode->value;
                if (isset($taken[$code]) || isset($accepted[$code])) {
                    $item->drawNewShortCode();
                    $colliding[] = $item;
                } else {
                    $accepted[$code] = true;
                }
            }
            $pending = $colliding;
        }
    }
}
