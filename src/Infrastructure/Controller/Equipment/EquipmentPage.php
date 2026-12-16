<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Equipment;

use App\Domain\Maintenance\MaintenanceCosts;
use App\Domain\Model\Association;
use App\Domain\Model\Equipment;
use App\Domain\Model\Inventory;
use App\Domain\Model\Maintenance;
use App\Domain\Model\MaintenanceOperation;
use App\Domain\Repository\InventoryRepository;
use App\Domain\Repository\MaintenanceOperationRepository;
use App\Domain\Repository\MaintenanceRepository;
use App\Infrastructure\Security\AssociationVoter;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * The context of the equipment page, that ShowEquipment renders, and that AddEquipmentUnit renders again with the
 * errors of its form. The maintenance section is for the admins of the association only (ADR 0026).
 */
final readonly class EquipmentPage
{
    public function __construct(
        private InventoryRepository $inventoryRepository,
        private MaintenanceOperationRepository $maintenanceOperationRepository,
        private MaintenanceRepository $maintenanceRepository,
        private AuthorizationCheckerInterface $authorizationChecker,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function context(Association $association, Equipment $equipment, ?FormView $unitForm): array
    {
        return [
            'association' => $association,
            'equipment' => $equipment,
            'unit_form' => $unitForm,
            'inventories' => $this->inventoryRepository->listByEquipment($association->id, $equipment->id),
            'can_start_inventory' => Inventory::canStart($equipment),
            'maintenance' => $this->maintenance($association, $equipment),
        ];
    }

    /**
     * @return array{planned: list<MaintenanceOperation>, maintenances: list<Maintenance>, costs: array<int, int>, today: \DateTimeImmutable}|null
     *                                                                                                                                             null for a member who is not an admin
     */
    private function maintenance(Association $association, Equipment $equipment): ?array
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
