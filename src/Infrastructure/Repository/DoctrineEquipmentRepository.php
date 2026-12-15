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
use App\Domain\ValueObject\ShortCode;
use App\Infrastructure\Doctrine\Type\AssociationIdType;
use App\Infrastructure\Doctrine\Type\CategoryIdType;
use App\Infrastructure\Doctrine\Type\ShortCodeType;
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

    public function paginateByAssociation(AssociationId $associationId, ?CategoryId $categoryId, int $page, int $maxPerPage): PagerfantaInterface
    {
        return $this->search($associationId, new EquipmentSearch($categoryId), $page, $maxPerPage);
    }

    public function search(AssociationId $associationId, EquipmentSearch $search, int $page, int $maxPerPage): PagerfantaInterface
    {
        // The join is many-to-one, and the units are filtered in subqueries: a row is one equipment, so the adapter can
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
            ->select('e', 'c')
            ->from(Equipment::class, 'e')
            ->join('e.category', 'c')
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
        $text = trim($search->query ?? '');
        if ('' !== $text) {
            $query
                ->andWhere(\sprintf(
                    'LOWER(e.name) LIKE :text OR LOWER(e.internalReference) LIKE :text OR LOWER(e.serialNumber) LIKE :text OR LOWER(e.location) LIKE :text OR LOWER(ATTRIBUTE_VALUES_TEXT(e.attributeValues)) LIKE :text OR EXISTS (SELECT 1 FROM %s lu WHERE lu.equipment = e AND (LOWER(lu.label) LIKE :text OR LOWER(ATTRIBUTE_VALUES_TEXT(lu.attributeValues)) LIKE :text))',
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
            ->select('e', 'c', 'u')
            ->from(Equipment::class, 'e')
            ->join('e.category', 'c')
            ->leftJoin('e.units', 'u')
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

    public function save(Equipment $equipment): void
    {
        $this->em->persist($equipment);
        $this->drawFreeShortCodes($equipment);
        $this->em->flush();
    }

    public function remove(Equipment $equipment): void
    {
        $this->em->remove($equipment);
        $this->em->flush();
    }

    /**
     * Draws a new short code for each new unit whose code is already taken, by a saved unit or by another new unit,
     * until every code is free. The unique index would otherwise reject the insert (ADR 0029).
     */
    private function drawFreeShortCodes(Equipment $equipment): void
    {
        $unitOfWork = $this->em->getUnitOfWork();
        $pending = array_filter($equipment->units(), $unitOfWork->isScheduledForInsert(...));
        $accepted = [];

        while ([] !== $pending) {
            /** @var list<string> $takenCodes */
            $takenCodes = $this->em->getConnection()->fetchFirstColumn(
                'SELECT short_code FROM equipment_unit WHERE short_code IN (?)',
                [array_values(array_map(static fn (EquipmentUnit $unit): string => $unit->shortCode->value, $pending))],
                [ArrayParameterType::STRING],
            );
            $taken = array_flip($takenCodes);

            $colliding = [];
            foreach ($pending as $unit) {
                $code = $unit->shortCode->value;
                if (isset($taken[$code]) || isset($accepted[$code])) {
                    $unit->drawNewShortCode();
                    $colliding[] = $unit;
                } else {
                    $accepted[$code] = true;
                }
            }
            $pending = $colliding;
        }
    }
}
