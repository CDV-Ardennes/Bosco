<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Equipment;

use App\Domain\Maintenance\MaintenanceCosts;
use App\Domain\Model\Association;
use App\Domain\Model\Equipment;
use App\Domain\Model\Maintenance;
use App\Domain\Model\MaintenanceOperation;
use App\Domain\Repository\MaintenanceOperationRepository;
use App\Domain\Repository\MaintenanceRepository;
use App\Infrastructure\Security\AssociationVoter;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * The data of the maintenance section of the equipment page. The section is for the admins of the association only
 * (ADR 0026).
 */
final readonly class EquipmentMaintenanceSection
{
    public function __construct(
        private MaintenanceOperationRepository $maintenanceOperationRepository,
        private MaintenanceRepository $maintenanceRepository,
        private AuthorizationCheckerInterface $authorizationChecker,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @return array{planned: list<MaintenanceOperation>, maintenances: list<Maintenance>, costs: array<int, int>, today: \DateTimeImmutable}|null
     *                                                                                                                                             null for a member who is not an admin
     */
    public function of(Association $association, Equipment $equipment): ?array
    {
        if (!$this->authorizationChecker->isGranted(AssociationVoter::ADMIN, $association)) {
            return null;
        }

        $maintenances = $this->maintenanceRepository->listByEquipment($association->id, $equipment->id);

        return [
            'planned' => $this->maintenanceOperationRepository->listPlanned($association->id, $equipment->id),
            'maintenances' => $maintenances,
            'costs' => MaintenanceCosts::perYear($maintenances),
            'today' => $this->clock->now(),
        ];
    }
}
