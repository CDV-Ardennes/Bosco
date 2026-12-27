<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Equipment;

use App\Domain\Maintenance\MaintenanceCosts;
use App\Domain\Model\Association;
use App\Domain\Model\Equipment;
use App\Domain\Model\Inventory;
use App\Domain\Model\Maintenance;
use App\Domain\Model\MaintenanceOperation;
use App\Domain\Model\ProcessingMode;
use App\Domain\Repository\InventoryRepository;
use App\Domain\Repository\MaintenanceOperationRepository;
use App\Domain\Repository\MaintenanceRepository;
use App\Domain\Repository\StorageLocationRepository;
use App\Infrastructure\Form\EquipmentUnitData;
use App\Infrastructure\Form\EquipmentUnitType;
use App\Infrastructure\Form\UsageGuideData;
use App\Infrastructure\Form\UsageGuideType;
use App\Infrastructure\Security\AssociationVoter;
use App\Infrastructure\Security\UsageGuideVoter;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * The context of the equipment page, that ShowEquipment renders, and that AddEquipmentUnit and AttachUsageGuide render
 * again with the errors of their form. The maintenance section is for the admins of the association only (ADR 0026).
 */
final readonly class EquipmentPage
{
    public function __construct(
        private InventoryRepository $inventoryRepository,
        private MaintenanceOperationRepository $maintenanceOperationRepository,
        private MaintenanceRepository $maintenanceRepository,
        private StorageLocationRepository $storageLocationRepository,
        private FormFactoryInterface $formFactory,
        private UrlGeneratorInterface $urls,
        private AuthorizationCheckerInterface $authorizationChecker,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param FormInterface<EquipmentUnitData>|null $unitForm       the submitted form, null for a new one
     * @param FormInterface<UsageGuideData>|null    $usageGuideForm the submitted form, null for a new one
     *
     * @return array<string, mixed>
     */
    public function context(Association $association, Equipment $equipment, ?FormInterface $unitForm = null, ?FormInterface $usageGuideForm = null): array
    {
        if (null === $unitForm && ProcessingMode::Pooled === $equipment->category->processingMode) {
            $unitForm = $this->unitForm($association, $equipment, new EquipmentUnitData($equipment));
        }
        if (null === $usageGuideForm && $this->authorizationChecker->isGranted(UsageGuideVoter::MANAGE, $association)) {
            $usageGuideForm = $this->usageGuideForm($association, $equipment, new UsageGuideData());
        }

        return [
            'association' => $association,
            'equipment' => $equipment,
            'unit_form' => $unitForm?->createView(),
            'usage_guide_form' => $usageGuideForm?->createView(),
            'inventories' => $this->inventoryRepository->listByEquipment($association->id, $equipment->id),
            'can_start_inventory' => Inventory::canStart($equipment),
            'maintenance' => $this->maintenance($association, $equipment),
        ];
    }

    /**
     * The form that adds a unit to a pooled equipment, sent to AddEquipmentUnit.
     *
     * @return FormInterface<EquipmentUnitData>
     */
    public function unitForm(Association $association, Equipment $equipment, EquipmentUnitData $data): FormInterface
    {
        /** @var FormInterface<EquipmentUnitData> $form the type also edits a unit, with another data class */
        $form = $this->formFactory->create(EquipmentUnitType::class, $data, [
            'action' => $this->urls->generate('equipment_unit_add', ['slug' => $association->slug->value, 'id' => (string) $equipment->id]),
            'attributes' => $equipment->category->attributes,
            'storage_locations' => $this->storageLocationRepository->listByAssociation($association->id),
            'inherited_attribute_values' => $equipment->attributeValues,
        ]);

        return $form;
    }

    /**
     * The form that attaches or replaces the usage guide, sent to AttachUsageGuide.
     *
     * @return FormInterface<UsageGuideData>
     */
    public function usageGuideForm(Association $association, Equipment $equipment, UsageGuideData $data): FormInterface
    {
        return $this->formFactory->create(UsageGuideType::class, $data, [
            'action' => $this->urls->generate('usage_guide_attach', ['slug' => $association->slug->value, 'id' => (string) $equipment->id]),
        ]);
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
