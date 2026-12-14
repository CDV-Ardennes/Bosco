<?php
declare(strict_types=1);

namespace App\Infrastructure\Repository;

use App\Domain\Exception\ChatException;
use App\Domain\Model\Conversation;
use App\Domain\Repository\ConversationRepository;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\ConversationId;
use App\Domain\ValueObject\Id\UserId;
use App\Infrastructure\Doctrine\Type\AssociationIdType;
use App\Infrastructure\Doctrine\Type\UserIdType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

#[AsAlias(ConversationRepository::class)]
final readonly class DoctrineConversationRepository implements ConversationRepository
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function get(AssociationId $associationId, UserId $userId, ConversationId $id): Conversation
    {
        return $this->em->getRepository(Conversation::class)->findOneBy(['id' => $id, 'association' => $associationId, 'user' => $userId])
            ?? throw ChatException::notFound($associationId, $userId, $id);
    }

    public function getById(ConversationId $id): Conversation
    {
        return $this->em->find(Conversation::class, $id) ?? throw ChatException::notFoundById($id);
    }

    public function listByUser(AssociationId $associationId, UserId $userId, int $limit): array
    {
        /** @var list<Conversation> $conversations */
        $conversations = $this->em->createQueryBuilder()
            ->select('c')
            ->from(Conversation::class, 'c')
            ->where('c.association = :association')
            ->andWhere('c.user = :user')
            ->setParameter('association', $associationId, AssociationIdType::NAME)
            ->setParameter('user', $userId, UserIdType::NAME)
            ->orderBy('c.updatedAt', 'DESC')
            ->addOrderBy('c.id', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        return $conversations;
    }

    public function save(Conversation $conversation): void
    {
        $this->em->persist($conversation);
        $this->em->flush();
    }

    public function delete(Conversation $conversation): void
    {
        $this->em->remove($conversation);
        $this->em->flush();
    }
}
