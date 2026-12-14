<?php
declare(strict_types=1);

namespace App\Infrastructure\Repository;

use App\Domain\Model\ChatUsage;
use App\Domain\Repository\ChatUsageRepository;
use App\Domain\ValueObject\Id\AssociationId;
use App\Infrastructure\Doctrine\Type\AssociationIdType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

#[AsAlias(ChatUsageRepository::class)]
final readonly class DoctrineChatUsageRepository implements ChatUsageRepository
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function save(ChatUsage $usage): void
    {
        $this->em->persist($usage);
        $this->em->flush();
    }

    public function totalForAssociation(AssociationId $associationId): int
    {
        return (int) $this->em->createQueryBuilder()
            ->select('COALESCE(SUM(u.inputTokens + u.outputTokens), 0)')
            ->from(ChatUsage::class, 'u')
            ->where('u.association = :association')
            ->setParameter('association', $associationId, AssociationIdType::NAME)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function totalsByAssociation(): array
    {
        /** @var list<array{association: string, total: int|string}> $rows */
        $rows = $this->em->createQueryBuilder()
            ->select('IDENTITY(u.association) AS association', 'SUM(u.inputTokens + u.outputTokens) AS total')
            ->from(ChatUsage::class, 'u')
            ->groupBy('u.association')
            ->getQuery()
            ->getArrayResult();

        $totals = [];
        foreach ($rows as $row) {
            $totals[(string) $row['association']] = (int) $row['total'];
        }

        return $totals;
    }
}
