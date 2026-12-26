<?php
declare(strict_types=1);

namespace App\Infrastructure\Repository;

use App\Domain\Exception\AssociationException;
use App\Domain\Model\Association;
use App\Domain\Repository\AssociationRepository;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Rna;
use App\Domain\ValueObject\Siret;
use App\Domain\ValueObject\Slug;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

#[AsAlias(AssociationRepository::class)]
final readonly class DoctrineAssociationRepository implements AssociationRepository
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function get(AssociationId $id): Association
    {
        return $this->em->find(Association::class, $id) ?? throw AssociationException::notFound($id);
    }

    public function getBySlug(Slug $slug): Association
    {
        return $this->em->getRepository(Association::class)->findOneBy(['slug' => $slug])
            ?? throw AssociationException::notFoundBySlug($slug);
    }

    public function listAll(): array
    {
        return $this->em->getRepository(Association::class)->findBy([], ['name' => 'ASC']);
    }

    public function slugExists(Slug $slug): bool
    {
        return $this->em->getRepository(Association::class)->count(['slug' => $slug]) > 0;
    }

    public function rnaExists(Rna $rna, ?AssociationId $exceptId = null): bool
    {
        return $this->isUsedByAnother(['rna' => $rna], $exceptId);
    }

    public function siretExists(Siret $siret, ?AssociationId $exceptId = null): bool
    {
        return $this->isUsedByAnother(['siret' => $siret], $exceptId);
    }

    public function save(Association $association): void
    {
        $this->em->persist($association);
        $this->em->flush();
    }

    public function remove(Association $association): void
    {
        $this->em->remove($association);
        $this->em->flush();
    }

    /**
     * @param array<string, object> $criteria on a unique column
     */
    private function isUsedByAnother(array $criteria, ?AssociationId $exceptId): bool
    {
        $association = $this->em->getRepository(Association::class)->findOneBy($criteria);

        return null !== $association && (null === $exceptId || !$association->id->equals($exceptId));
    }
}
