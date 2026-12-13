<?php
declare(strict_types=1);

namespace App\Infrastructure\Repository;

use App\Domain\Exception\DefectReportException;
use App\Domain\Model\DefectReport;
use App\Domain\Model\DefectReportStatus;
use App\Domain\Repository\DefectReportRepository;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\DefectReportId;
use App\Infrastructure\Doctrine\Type\AssociationIdType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

#[AsAlias(DefectReportRepository::class)]
final readonly class DoctrineDefectReportRepository implements DefectReportRepository
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function get(AssociationId $associationId, DefectReportId $id): DefectReport
    {
        return $this->em->getRepository(DefectReport::class)->findOneBy(['id' => $id, 'association' => $associationId])
            ?? throw DefectReportException::notFound($associationId, $id);
    }

    public function listByAssociation(AssociationId $associationId, DefectReportStatus $status): array
    {
        /** @var list<DefectReport> $reports */
        $reports = $this->em->createQueryBuilder()
            ->select('r', 'e', 'u')
            ->from(DefectReport::class, 'r')
            ->join('r.equipment', 'e')
            ->leftJoin('r.unit', 'u')
            ->where('r.association = :association')
            ->andWhere('r.status = :status')
            ->setParameter('association', $associationId, AssociationIdType::NAME)
            ->setParameter('status', $status->value)
            ->orderBy('r.createdAt', 'DESC')
            ->addOrderBy('r.id', 'DESC')
            ->getQuery()
            ->getResult();

        return $reports;
    }

    public function save(DefectReport $report): void
    {
        $this->em->persist($report);
        $this->em->flush();
    }
}
