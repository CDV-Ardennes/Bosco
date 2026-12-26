<?php
declare(strict_types=1);

namespace App\Infrastructure\Repository;

use App\Domain\Exception\UserException;
use App\Domain\Model\Role;
use App\Domain\Model\User;
use App\Domain\Repository\UserRepository;
use App\Domain\Repository\UserSearch;
use App\Domain\ValueObject\Email;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\UserId;
use App\Infrastructure\Doctrine\Type\AssociationIdType;
use App\Infrastructure\Doctrine\Type\EmailType;
use Doctrine\ORM\EntityManagerInterface;
use Pagerfanta\Doctrine\ORM\QueryAdapter;
use Pagerfanta\Pagerfanta;
use Pagerfanta\PagerfantaInterface;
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

    public function getById(UserId $id): User
    {
        return $this->em->find(User::class, $id) ?? throw UserException::notFoundOnPlatform($id);
    }

    public function search(UserSearch $search, int $page, int $maxPerPage): PagerfantaInterface
    {
        $query = $this->em->createQueryBuilder()
            ->select('u', 'a')
            ->from(User::class, 'u')
            ->leftJoin('u.association', 'a')
            ->orderBy('u.lastName')
            ->addOrderBy('u.firstName')
            ->addOrderBy('u.email');

        if (null !== $search->associationId) {
            $query->andWhere('u.association = :association')->setParameter('association', $search->associationId, AssociationIdType::NAME);
        }
        $text = trim($search->query ?? '');
        if ('' !== $text) {
            // CONCAT of Doctrine is the || of PostgreSQL, which gives null when a name is null.
            $query
                ->andWhere("LOWER(u.email) LIKE :text OR LOWER(CONCAT(COALESCE(u.firstName, ''), ' ', COALESCE(u.lastName, ''))) LIKE :text OR LOWER(CONCAT(COALESCE(u.lastName, ''), ' ', COALESCE(u.firstName, ''))) LIKE :text")
                ->setParameter('text', '%'.addcslashes(mb_strtolower($text), '%_\\').'%');
        }

        // The join is many-to-one: a row is one user, so the adapter can skip the query that fetches the ids first.
        /** @var QueryAdapter<User> $adapter */
        $adapter = new QueryAdapter($query, fetchJoinCollection: false);

        $pager = new Pagerfanta($adapter);
        $pager->setMaxPerPage($maxPerPage);
        $pager->setCurrentPage($page);

        return $pager;
    }

    public function countByAssociation(): array
    {
        /** @var list<array{association: string, total: int|string}> $rows */
        $rows = $this->em->createQueryBuilder()
            ->select('IDENTITY(u.association) AS association', 'COUNT(u.id) AS total')
            ->from(User::class, 'u')
            ->where('u.association IS NOT NULL')
            ->groupBy('u.association')
            ->getQuery()
            ->getArrayResult();

        $counts = [];
        foreach ($rows as $row) {
            $counts[(string) $row['association']] = (int) $row['total'];
        }

        return $counts;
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
        // Each request of a logged-in user calls this method, then checks that their association is active (ADR 0035):
        // the join saves a query.
        /** @var User|null $user */
        $user = $this->em->createQueryBuilder()
            ->select('u', 'a')
            ->from(User::class, 'u')
            ->leftJoin('u.association', 'a')
            ->where('u.email = :email')
            ->setParameter('email', $email, EmailType::NAME)
            ->getQuery()
            ->getOneOrNullResult();

        return $user;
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
