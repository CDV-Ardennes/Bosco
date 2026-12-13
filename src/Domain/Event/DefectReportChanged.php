<?php
declare(strict_types=1);

namespace App\Domain\Event;

final readonly class DefectReportChanged extends LifecycleEvent
{
    public function action(): string
    {
        return 'defect_report.changed';
    }
}
