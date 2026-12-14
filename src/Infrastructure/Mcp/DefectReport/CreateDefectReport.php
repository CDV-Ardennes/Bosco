<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\DefectReport;

use ApiPlatform\Metadata\McpTool;
use App\Domain\Model\DefectReport;
use App\Infrastructure\Security\AssociationVoter;

#[McpTool(
    name: 'create_defect_report',
    description: 'Reports a defect on a piece of equipment, or on one unit of a pooled equipment, with an optional photo. The reporter is the owner of the access token. The admins of the association are notified. A decommissioned item cannot be reported.',
    annotations: ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false],
    security: 'is_granted("'.AssociationVoter::MEMBER.'", user.association)',
    input: CreateDefectReportInput::class,
    processor: CreateDefectReportProcessor::class,
)]
final readonly class CreateDefectReport
{
    public function __construct(
        public string $defectReportId,
        /** pending: an admin will acknowledge or ignore it */
        public string $status,
        public string $equipmentId,
        public string $equipmentName,
        public ?string $unitLabel,
        public bool $hasPhoto,
    ) {
    }

    public static function fromReport(DefectReport $report): self
    {
        return new self(
            (string) $report->id,
            $report->status->value,
            (string) $report->equipment->id,
            $report->equipment->name,
            $report->unit?->label,
            null !== $report->photoPath,
        );
    }
}
