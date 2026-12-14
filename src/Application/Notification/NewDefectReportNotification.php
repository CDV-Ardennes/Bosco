<?php
declare(strict_types=1);

namespace App\Application\Notification;

use App\Domain\Model\Association;
use App\Domain\Model\DefectReport;
use App\Domain\Notification\AssociationNotificationPayload;

/**
 * Someone reported a defect through the public form (ADR 0017). The admins also get an email, because a defect can
 * make an item unsafe.
 */
final readonly class NewDefectReportNotification implements AssociationNotificationPayload
{
    /**
     * @param array<string, string> $parameters
     */
    private function __construct(
        private Association $association,
        private string $descriptionKey,
        private array $parameters,
        private string $reportId,
    ) {
    }

    public static function fromDefectReport(DefectReport $report): self
    {
        $parameters = ['%title%' => $report->title, '%equipment%' => $report->equipment->name];
        if (null !== $report->unit) {
            $parameters['%unit%'] = $report->unit->label;
        }

        return new self(
            $report->association,
            null === $report->unit ? 'notification.new_defect_report.description' : 'notification.new_defect_report.description_unit',
            $parameters,
            (string) $report->id,
        );
    }

    public function association(): Association
    {
        return $this->association;
    }

    public function titleKey(): string
    {
        return 'notification.new_defect_report.title';
    }

    public function descriptionKey(): string
    {
        return $this->descriptionKey;
    }

    public function parameters(): array
    {
        return $this->parameters;
    }

    public function actionRoute(): string
    {
        return 'defect_report_show';
    }

    public function actionParams(): array
    {
        return ['id' => $this->reportId];
    }

    public function shouldSendEmail(): bool
    {
        return true;
    }
}
