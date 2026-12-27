<?php
declare(strict_types=1);

namespace App\Application\Audit;

use App\Domain\Event\AssociationChanged;
use App\Domain\Event\AssociationCreated;
use App\Domain\Event\CategoryChanged;
use App\Domain\Event\CategoryCreated;
use App\Domain\Event\CategoryDeleted;
use App\Domain\Event\DefectReportChanged;
use App\Domain\Event\DefectReportCreated;
use App\Domain\Event\DefectReportDeleted;
use App\Domain\Event\EquipmentChanged;
use App\Domain\Event\EquipmentCreated;
use App\Domain\Event\EquipmentDeleted;
use App\Domain\Event\EquipmentUnitChanged;
use App\Domain\Event\EquipmentUnitCreated;
use App\Domain\Event\EquipmentUnitDeleted;
use App\Domain\Event\InventoryChanged;
use App\Domain\Event\InventoryCreated;
use App\Domain\Event\InventoryDeleted;
use App\Domain\Event\InventorySheetChanged;
use App\Domain\Event\InventorySheetCreated;
use App\Domain\Event\InventorySheetDeleted;
use App\Domain\Event\MaintenanceChanged;
use App\Domain\Event\MaintenanceCreated;
use App\Domain\Event\MaintenanceDeleted;
use App\Domain\Event\MaintenanceOperationChanged;
use App\Domain\Event\MaintenanceOperationCreated;
use App\Domain\Event\MaintenanceOperationDeleted;
use App\Domain\Event\PersonalAccessTokenChanged;
use App\Domain\Event\PersonalAccessTokenCreated;
use App\Domain\Event\PersonalAccessTokenDeleted;
use App\Domain\Event\StorageLocationChanged;
use App\Domain\Event\StorageLocationCreated;
use App\Domain\Event\StorageLocationDeleted;
use App\Domain\Event\UserChanged;
use App\Domain\Event\UserCreated;
use App\Domain\Event\UserDeleted;
use App\Domain\Model\AuditLog;
use App\Domain\Repository\AuditLogRepository;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Listens to every lifecycle event but AssociationDeleted: deleting an association deletes its audit log.
 */
#[AsEventListener]
final readonly class RecordAuditLog
{
    public function __construct(private AuditLogRepository $auditLogRepository)
    {
    }

    public function __invoke(
        AssociationCreated|AssociationChanged
        |UserCreated|UserChanged|UserDeleted
        |CategoryCreated|CategoryChanged|CategoryDeleted
        |StorageLocationCreated|StorageLocationChanged|StorageLocationDeleted
        |EquipmentCreated|EquipmentChanged|EquipmentDeleted
        |EquipmentUnitCreated|EquipmentUnitChanged|EquipmentUnitDeleted
        |InventoryCreated|InventoryChanged|InventoryDeleted
        |InventorySheetCreated|InventorySheetChanged|InventorySheetDeleted
        |DefectReportCreated|DefectReportChanged|DefectReportDeleted
        |MaintenanceCreated|MaintenanceChanged|MaintenanceDeleted
        |MaintenanceOperationCreated|MaintenanceOperationChanged|MaintenanceOperationDeleted
        |PersonalAccessTokenCreated|PersonalAccessTokenChanged|PersonalAccessTokenDeleted $event,
    ): void {
        $this->auditLogRepository->add(AuditLog::record($event));
    }
}
