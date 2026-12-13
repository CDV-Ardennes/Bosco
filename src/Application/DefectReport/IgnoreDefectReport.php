<?php
declare(strict_types=1);

namespace App\Application\DefectReport;

use App\Domain\Model\DefectReport;
use App\Domain\Model\User;
use App\Domain\Repository\DefectReportRepository;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\DefectReportId;

final readonly class IgnoreDefectReport
{
    public function __construct(private DefectReportRepository $defectReportRepository)
    {
    }

    public function __invoke(AssociationId $associationId, DefectReportId $id, User $member): DefectReport
    {
        $report = $this->defectReportRepository->get($associationId, $id);
        $report->ignore($member);
        $this->defectReportRepository->save($report);

        return $report;
    }
}
