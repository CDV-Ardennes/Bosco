<?php
declare(strict_types=1);

namespace App\Application\Maintenance;

use App\Domain\Exception\MaintenanceException;
use App\Domain\Repository\MaintenanceRepository;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\MaintenanceId;
use App\Domain\ValueObject\PerformedOperation;
use App\Domain\ValueObject\Performer;

/**
 * Changes a maintenance: its date, performer and comment, and its operations. The operations left out are deleted.
 */
final readonly class UpdateMaintenance
{
    public function __construct(private MaintenanceRepository $maintenanceRepository)
    {
    }

    /**
     * @param array<string, PerformedOperation> $operations    the operations to keep, by id
     * @param list<PerformedOperation>          $newOperations
     *
     * @throws MaintenanceException when the maintenance does not exist, or a rule of the maintenance is broken
     */
    public function __invoke(
        AssociationId $associationId,
        MaintenanceId $id,
        \DateTimeImmutable $date,
        Performer $performer,
        ?string $comment,
        array $operations,
        array $newOperations,
    ): void {
        $maintenance = $this->maintenanceRepository->get($associationId, $id);
        $maintenance->revise($date, $performer, $comment, $operations, $newOperations);
        $this->maintenanceRepository->save($maintenance);
    }
}
