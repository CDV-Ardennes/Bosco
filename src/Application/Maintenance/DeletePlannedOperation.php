<?php
declare(strict_types=1);

namespace App\Application\Maintenance;

use App\Domain\Exception\MaintenanceException;
use App\Domain\Repository\MaintenanceOperationRepository;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\MaintenanceOperationId;

/**
 * Deletes a planned operation. An operation of a maintenance is deleted with the maintenance, or from its edit form.
 */
final readonly class DeletePlannedOperation
{
    public function __construct(private MaintenanceOperationRepository $maintenanceOperationRepository)
    {
    }

    /**
     * @throws MaintenanceException when the operation does not exist or is part of a maintenance
     */
    public function __invoke(AssociationId $associationId, MaintenanceOperationId $id): void
    {
        $operation = $this->maintenanceOperationRepository->get($associationId, $id);
        if (!$operation->isPlanned()) {
            throw MaintenanceException::operationNotPlanned();
        }

        $this->maintenanceOperationRepository->remove($operation);
    }
}
