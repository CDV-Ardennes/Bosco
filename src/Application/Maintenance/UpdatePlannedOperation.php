<?php
declare(strict_types=1);

namespace App\Application\Maintenance;

use App\Domain\Exception\MaintenanceException;
use App\Domain\Repository\MaintenanceOperationRepository;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\MaintenanceOperationId;

/**
 * Changes the name, the date and the note of a planned operation.
 */
final readonly class UpdatePlannedOperation
{
    public function __construct(private MaintenanceOperationRepository $maintenanceOperationRepository)
    {
    }

    /**
     * @throws MaintenanceException when the operation does not exist or is part of a maintenance, or the name is invalid
     */
    public function __invoke(AssociationId $associationId, MaintenanceOperationId $id, string $name, \DateTimeImmutable $date, ?string $note): void
    {
        $operation = $this->maintenanceOperationRepository->get($associationId, $id);
        $operation->reschedule($name, $date, $note);
        $this->maintenanceOperationRepository->save($operation);
    }
}
