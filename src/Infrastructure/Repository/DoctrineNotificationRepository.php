<?php
declare(strict_types=1);

namespace App\Infrastructure\Repository;

use App\Domain\Exception\NotificationException;
use App\Domain\Model\Notification;
use App\Domain\Repository\NotificationRepository;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\NotificationId;
use App\Infrastructure\Doctrine\Type\AssociationIdType;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Pagerfanta\Doctrine\ORM\QueryAdapter;
use Pagerfanta\Pagerfanta;
use Pagerfanta\PagerfantaInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

#[AsAlias(NotificationRepository::class)]
final readonly class DoctrineNotificationRepository implements NotificationRepository
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function get(AssociationId $associationId, NotificationId $id): Notification
    {
        return $this->em->getRepository(Notification::class)->findOneBy(['id' => $id, 'association' => $associationId])
            ?? throw NotificationException::notFound($associationId, $id);
    }

    public function paginateByAssociation(AssociationId $associationId, int $page, int $maxPerPage): PagerfantaInterface
    {
        $query = $this->em->createQueryBuilder()
            ->select('n')
            ->from(Notification::class, 'n')
            ->where('n.association = :association')
            ->setParameter('association', $associationId, AssociationIdType::NAME)
            ->orderBy('n.createdAt', 'DESC')
            ->addOrderBy('n.id', 'DESC');

        /** @var QueryAdapter<Notification> $adapter */
        $adapter = new QueryAdapter($query, fetchJoinCollection: false);

        $pager = new Pagerfanta($adapter);
        $pager->setMaxPerPage($maxPerPage);
        $pager->setCurrentPage($page);

        return $pager;
    }

    public function countUnread(AssociationId $associationId): int
    {
        return (int) $this->em->createQueryBuilder()
            ->select('COUNT(n.id)')
            ->from(Notification::class, 'n')
            ->where('n.association = :association')
            ->andWhere('n.readAt IS NULL')
            ->setParameter('association', $associationId, AssociationIdType::NAME)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function markAllAsRead(AssociationId $associationId, \DateTimeImmutable $readAt): void
    {
        $this->em->createQueryBuilder()
            ->update(Notification::class, 'n')
            ->set('n.readAt', ':readAt')
            ->set('n.updatedAt', ':readAt')
            ->where('n.association = :association')
            ->andWhere('n.readAt IS NULL')
            ->setParameter('readAt', $readAt, Types::DATETIME_IMMUTABLE)
            ->setParameter('association', $associationId, AssociationIdType::NAME)
            ->getQuery()
            ->execute();
    }

    public function save(Notification $notification): void
    {
        $this->em->persist($notification);
        $this->em->flush();
    }
}
