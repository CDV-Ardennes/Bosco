<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Maintenance;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Domain\Model\MaintenanceOperation;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\Repository\MaintenanceOperationRepository;
use App\Domain\Repository\MaintenanceRepository;
use App\Domain\ValueObject\Id\EquipmentId;
use App\Infrastructure\Mcp\CurrentMember;
use App\Infrastructure\Mcp\InvalidToolInput;
use Pagerfanta\Exception\OutOfRangeCurrentPageException;
use Symfony\Component\Clock\ClockInterface;

/**
 * @implements ProcessorInterface<ListMaintenanceInput, ListMaintenance>
 */
final readonly class ListMaintenanceProcessor implements ProcessorInterface
{
    public const int MAX_PER_PAGE = 25;

    public function __construct(
        private EquipmentRepository $equipmentRepository,
        private MaintenanceOperationRepository $maintenanceOperationRepository,
        private MaintenanceRepository $maintenanceRepository,
        private CurrentMember $currentMember,
        private ClockInterface $clock,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ListMaintenance
    {
        $associationId = $this->currentMember->association()->id;
        // Checks that the equipment exists in the association.
        $equipmentId = null === $data->equipmentId ? null : $this->equipmentRepository->get($associationId, new EquipmentId($data->equipmentId))->id;

        try {
            $pager = $this->maintenanceRepository->paginate($associationId, $equipmentId, $data->page, self::MAX_PER_PAGE);
        } catch (OutOfRangeCurrentPageException) {
            throw new InvalidToolInput(\sprintf('The page %d does not exist.', $data->page));
        }

        $today = $this->clock->now();

        return new ListMaintenance(
            array_map(
                static fn (MaintenanceOperation $operation): PlannedOperationView => PlannedOperationView::fromOperation($operation, $today),
                $this->maintenanceOperationRepository->listPlanned($associationId, $equipmentId),
            ),
            array_map(MaintenanceView::fromMaintenance(...), array_values(iterator_to_array($pager->getCurrentPageResults()))),
            $pager->getCurrentPage(),
            $pager->getNbPages(),
            $pager->getNbResults(),
        );
    }
}
