<?php
declare(strict_types=1);

namespace App\Infrastructure\Repository;

use App\Domain\Exception\CategoryException;
use App\Domain\Model\Category;
use App\Domain\Repository\CategoryRepository;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\CategoryId;
use App\Infrastructure\Doctrine\Type\AssociationIdType;
use App\Infrastructure\Doctrine\Type\CategoryIdType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

#[AsAlias(CategoryRepository::class)]
final readonly class DoctrineCategoryRepository implements CategoryRepository
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function get(AssociationId $associationId, CategoryId $id): Category
    {
        return $this->em->getRepository(Category::class)->findOneBy(['id' => $id, 'association' => $associationId])
            ?? throw CategoryException::notFound($associationId, $id);
    }

    public function listByAssociation(AssociationId $associationId): array
    {
        return $this->em->getRepository(Category::class)->findBy(['association' => $associationId], ['name' => 'ASC']);
    }

    public function nameExists(AssociationId $associationId, string $name, ?CategoryId $except = null): bool
    {
        $query = $this->em->createQueryBuilder()
            ->select('1')
            ->from(Category::class, 'c')
            ->where('c.association = :association')
            ->andWhere('LOWER(c.name) = :name')
            ->setParameter('association', $associationId, AssociationIdType::NAME)
            ->setParameter('name', mb_strtolower(trim($name)))
            ->setMaxResults(1);

        if (null !== $except) {
            $query->andWhere('c.id <> :except')->setParameter('except', $except, CategoryIdType::NAME);
        }

        return [] !== $query->getQuery()->getScalarResult();
    }

    public function save(Category $category): void
    {
        $this->em->persist($category);
        $this->em->flush();
    }

    public function remove(Category $category): void
    {
        $this->em->remove($category);
        $this->em->flush();
    }
}
