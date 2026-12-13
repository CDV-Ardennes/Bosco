<?php
declare(strict_types=1);

namespace App\Domain\Model;

/**
 * The triage of a defect report (ADR 0017). Acknowledged and Ignored are final.
 */
enum DefectReportStatus: string
{
    case Pending = 'pending';
    case Acknowledged = 'acknowledged';
    case Ignored = 'ignored';
}
