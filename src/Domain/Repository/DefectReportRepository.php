<?php
declare(strict_types=1);

namespace App\Domain\Repository;

use App\Domain\Exception\DefectReportException;
use App\Domain\Model\DefectReport;
use App\Domain\Model\DefectReportStatus;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\DefectReportId;

interface DefectReportRepository
{
    /**
     * @throws DefectReportException when the report does not exist or belongs to another association
     */
    public function get(AssociationId $associationId, DefectReportId $id): DefectReport;

    /**
     * @return list<DefectReport> the most recent first
     */
    public function listByAssociation(AssociationId $associationId, DefectReportStatus $status): array;

    public function save(DefectReport $report): void;
}
