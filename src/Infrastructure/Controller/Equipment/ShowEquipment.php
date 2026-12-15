<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Equipment;

use App\Domain\Exception\EquipmentException;
use App\Domain\Model\Association;
use App\Domain\Model\Inventory;
use App\Domain\Model\ProcessingMode;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\Repository\InventoryRepository;
use App\Domain\ValueObject\Id\EquipmentId;
use App\Infrastructure\Form\EquipmentUnitData;
use App\Infrastructure\Form\EquipmentUnitType;
use App\Infrastructure\Security\AssociationVoter;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Twig\Environment;

#[Route(
    '/{slug}/materiel/{id}',
    name: 'equipment_show',
    requirements: ['slug' => Requirement::ASCII_SLUG, 'id' => Requirement::UUID],
    methods: ['GET'],
)]
#[IsGranted(AssociationVoter::MEMBER, subject: 'association')]
final readonly class ShowEquipment
{
    public function __construct(
        private EquipmentRepository $equipmentRepository,
        private InventoryRepository $inventoryRepository,
        private EquipmentMaintenanceSection $maintenanceSection,
        private FormFactoryInterface $formFactory,
        private UrlGeneratorInterface $urls,
        private Environment $twig,
    ) {
    }

    public function __invoke(Association $association, string $id): Response
    {
        try {
            $equipment = $this->equipmentRepository->get($association->id, new EquipmentId($id));
        } catch (EquipmentException $e) {
            throw new NotFoundHttpException($e->getMessage(), $e);
        }

        $unitForm = null;
        if (ProcessingMode::Pooled === $equipment->category->processingMode) {
            $unitForm = $this->formFactory->create(EquipmentUnitType::class, new EquipmentUnitData($equipment), [
                'action' => $this->urls->generate('equipment_unit_add', ['slug' => $association->slug->value, 'id' => (string) $equipment->id]),
                'attributes' => $equipment->category->attributes,
                'inherited_attribute_values' => $equipment->attributeValues,
            ])->createView();
        }

        return new Response($this->twig->render('equipment/show.html.twig', [
            'association' => $association,
            'equipment' => $equipment,
            'unit_form' => $unitForm,
            'inventories' => $this->inventoryRepository->listByEquipment($association->id, $equipment->id),
            'can_start_inventory' => Inventory::canStart($equipment),
            'maintenance' => $this->maintenanceSection->of($association, $equipment),
        ]));
    }
}
