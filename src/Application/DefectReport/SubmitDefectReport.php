<?php
declare(strict_types=1);

namespace App\Application\DefectReport;

use App\Application\Notification\NewDefectReportNotification;
use App\Application\Notification\NotifyAssociation;
use App\Application\Photo\PhotoUpload;
use App\Domain\Model\DefectReport;
use App\Domain\Repository\DefectReportRepository;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\Service\PhotoStorage;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\EquipmentId;
use App\Domain\ValueObject\Id\EquipmentUnitId;
use App\Domain\ValueObject\Reporter;

/**
 * Records a defect report sent through the public form (ADR 0017). The photo is stored before the report is saved, and
 * deleted when the saving fails. The admins of the association are notified after the saving (ADR 0020).
 */
final readonly class SubmitDefectReport
{
    public function __construct(
        private EquipmentRepository $equipmentRepository,
        private DefectReportRepository $defectReportRepository,
        private PhotoStorage $photoStorage,
        private NotifyAssociation $notifyAssociation,
    ) {
    }

    public function __invoke(
        AssociationId $associationId,
        EquipmentId $equipmentId,
        ?EquipmentUnitId $unitId,
        string $title,
        string $description,
        Reporter $reporter,
        ?PhotoUpload $photo,
    ): DefectReport {
        $equipment = $this->equipmentRepository->get($associationId, $equipmentId);
        $unit = null === $unitId ? null : $equipment->unit($unitId);
        $report = DefectReport::submit($equipment, $unit, $title, $description, $reporter);

        $stored = null;
        if (null !== $photo) {
            $stored = $report->photoPathFor($photo->extension);
            $this->photoStorage->store($stored, $photo->contents);
            $report->attachPhoto($stored);
        }

        try {
            $this->defectReportRepository->save($report);
        } catch (\Throwable $e) {
            if (null !== $stored) {
                $this->photoStorage->delete($stored);
            }

            throw $e;
        }

        ($this->notifyAssociation)(NewDefectReportNotification::fromDefectReport($report));

        return $report;
    }
}
