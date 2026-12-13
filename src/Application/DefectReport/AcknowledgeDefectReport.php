<?php
declare(strict_types=1);

namespace App\Application\DefectReport;

use App\Domain\Exception\DefectReportException;
use App\Domain\Model\DefectReport;
use App\Domain\Model\EquipmentState;
use App\Domain\Model\User;
use App\Domain\Repository\DefectReportRepository;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\Service\TransactionRunner;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\DefectReportId;
use Finite\StateMachine;

/**
 * Acknowledges a defect report. When asked, puts the reported item out of service, and saves the equipment and the
 * report in one transaction (ADR 0017).
 */
final readonly class AcknowledgeDefectReport
{
    public function __construct(
        private DefectReportRepository $defectReportRepository,
        private EquipmentRepository $equipmentRepository,
        private TransactionRunner $transactionRunner,
        private StateMachine $stateMachine,
    ) {
    }

    /**
     * @throws DefectReportException when the report is already processed, or the item cannot be put out of service
     */
    public function __invoke(AssociationId $associationId, DefectReportId $id, bool $putOutOfService, User $member): DefectReport
    {
        $report = $this->defectReportRepository->get($associationId, $id);
        $equipment = $report->equipment;

        if ($putOutOfService) {
            if (!$report->isPending()) {
                throw DefectReportException::alreadyProcessed();
            }
            if (!$report->canPutOutOfService()) {
                throw DefectReportException::cannotPutOutOfService();
            }

            if (null !== $report->unit) {
                $equipment->changeUnitStateTo($this->stateMachine, $report->unit->id, EquipmentState::OutOfService);
            } else {
                $equipment->changeStateTo($this->stateMachine, EquipmentState::OutOfService);
            }
        }
        $report->acknowledge($member);

        $this->transactionRunner->run(function () use ($equipment, $report): void {
            $this->equipmentRepository->save($equipment);
            $this->defectReportRepository->save($report);
        });

        return $report;
    }
}
