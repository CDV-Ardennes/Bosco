<?php
declare(strict_types=1);

namespace App\Application\Maintenance;

use App\Domain\Exception\MaintenanceException;
use App\Domain\Repository\MaintenanceRepository;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\MaintenanceId;

/**
 * Deletes a maintenance and all its operations, the ones that were planned before included.
 */
final readonly class DeleteMaintenance
{
    public function __construct(private MaintenanceRepository $maintenanceRepository)
    {
    }

    /**
     * @throws MaintenanceException when the maintenance does not exist
     */
    public function __invoke(AssociationId $associationId, MaintenanceId $id): void
    {
        $this->maintenanceRepository->remove($this->maintenanceRepository->get($associationId, $id));
    }
}
