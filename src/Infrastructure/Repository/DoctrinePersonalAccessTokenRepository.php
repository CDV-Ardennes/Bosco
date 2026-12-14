<?php
declare(strict_types=1);

namespace App\Infrastructure\Repository;

use App\Domain\Exception\PersonalAccessTokenException;
use App\Domain\Model\PersonalAccessToken;
use App\Domain\Repository\PersonalAccessTokenRepository;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\PersonalAccessTokenId;
use App\Domain\ValueObject\Id\UserId;
use App\Infrastructure\Doctrine\Type\AssociationIdType;
use App\Infrastructure\Doctrine\Type\PersonalAccessTokenIdType;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

#[AsAlias(PersonalAccessTokenRepository::class)]
final readonly class DoctrinePersonalAccessTokenRepository implements PersonalAccessTokenRepository
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function get(AssociationId $associationId, PersonalAccessTokenId $id): PersonalAccessToken
    {
        return $this->em->getRepository(PersonalAccessToken::class)->findOneBy(['id' => $id, 'association' => $associationId])
            ?? throw PersonalAccessTokenException::notFound($associationId, $id);
    }

    public function findByHash(string $tokenHash): ?PersonalAccessToken
    {
        return $this->em->getRepository(PersonalAccessToken::class)->findOneBy(['tokenHash' => $tokenHash]);
    }

    public function listByUser(AssociationId $associationId, UserId $userId): array
    {
        return $this->em->getRepository(PersonalAccessToken::class)->findBy(
            ['association' => $associationId, 'user' => $userId],
            ['createdAt' => 'DESC', 'id' => 'DESC'],
        );
    }

    public function listByAssociation(AssociationId $associationId): array
    {
        /** @var list<PersonalAccessToken> $tokens */
        $tokens = $this->em->createQueryBuilder()
            ->select('t', 'u')
            ->from(PersonalAccessToken::class, 't')
            ->join('t.user', 'u')
            ->where('t.association = :association')
            ->setParameter('association', $associationId, AssociationIdType::NAME)
            ->orderBy('t.createdAt', 'DESC')
            ->addOrderBy('t.id', 'DESC')
            ->getQuery()
            ->getResult();

        return $tokens;
    }

    public function save(PersonalAccessToken $token): void
    {
        $this->em->persist($token);
        $this->em->flush();
    }

    public function markUsed(PersonalAccessTokenId $id, \DateTimeImmutable $usedAt): void
    {
        $this->em->createQueryBuilder()
            ->update(PersonalAccessToken::class, 't')
            ->set('t.lastUsedAt', ':usedAt')
            ->where('t.id = :id')
            ->setParameter('usedAt', $usedAt, Types::DATETIME_IMMUTABLE)
            ->setParameter('id', $id, PersonalAccessTokenIdType::NAME)
            ->getQuery()
            ->execute();
    }
}
