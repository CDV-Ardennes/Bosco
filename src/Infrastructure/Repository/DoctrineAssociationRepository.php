<?php
declare(strict_types=1);

namespace App\Infrastructure\Repository;

use App\Domain\Exception\AssociationException;
use App\Domain\Model\Association;
use App\Domain\Repository\AssociationRepository;
use App\Domain\ValueObject\Host;
use App\Domain\ValueObject\Id\AssociationId;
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

    public function findByHost(Host $host): ?Association
    {
        return $this->em->getRepository(Association::class)->findOneBy(['host' => $host]);
    }

    public function listAll(): array
    {
        return $this->em->getRepository(Association::class)->findBy([], ['name' => 'ASC']);
    }

    public function slugExists(Slug $slug): bool
    {
        return $this->em->getRepository(Association::class)->count(['slug' => $slug]) > 0;
    }

    public function save(Association $association): void
    {
        $this->em->persist($association);
        $this->em->flush();
    }
}
