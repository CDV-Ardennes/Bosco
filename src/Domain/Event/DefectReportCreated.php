<?php
declare(strict_types=1);

namespace App\Domain\Event;

final readonly class DefectReportCreated extends LifecycleEvent
{
    public function action(): string
    {
        return 'defect_report.created';
    }
}
