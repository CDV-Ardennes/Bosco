<?php
declare(strict_types=1);

namespace App\Infrastructure\Repository;

use App\Domain\Exception\UserException;
use App\Domain\Model\Role;
use App\Domain\Model\User;
use App\Domain\Repository\UserRepository;
use App\Domain\ValueObject\Email;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\UserId;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

#[AsAlias(UserRepository::class)]
final readonly class DoctrineUserRepository implements UserRepository
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function get(AssociationId $associationId, UserId $id): User
    {
        return $this->em->getRepository(User::class)->findOneBy(['id' => $id, 'association' => $associationId])
            ?? throw UserException::notFound($associationId, $id);
    }

    public function listByAssociation(AssociationId $associationId): array
    {
        return $this->em->getRepository(User::class)->findBy(
            ['association' => $associationId],
            ['lastName' => 'ASC', 'firstName' => 'ASC', 'email' => 'ASC'],
        );
    }

    public function listAdminsByAssociation(AssociationId $associationId): array
    {
        return $this->em->getRepository(User::class)->findBy(
            ['association' => $associationId, 'role' => Role::AssociationAdmin],
            ['lastName' => 'ASC', 'firstName' => 'ASC'],
        );
    }

    public function findByEmail(Email $email): ?User
    {
        return $this->em->getRepository(User::class)->findOneBy(['email' => $email]);
    }

    public function save(User $user): void
    {
        $this->em->persist($user);
        $this->em->flush();
    }

    public function remove(User $user): void
    {
        $this->em->remove($user);
        $this->em->flush();
    }
}
