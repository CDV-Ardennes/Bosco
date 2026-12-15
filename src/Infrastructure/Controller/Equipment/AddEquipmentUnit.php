<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Equipment;

use App\Application\Inventory\AddEquipmentUnit as AddEquipmentUnitUseCase;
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
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Twig\Environment;

/**
 * Handles the unit form of the show page of a pooled equipment, and renders that page again when the form is not valid.
 */
#[Route(
    '/{slug}/materiel/{id}/units',
    name: 'equipment_unit_add',
    requirements: ['slug' => Requirement::ASCII_SLUG, 'id' => Requirement::UUID],
    methods: ['POST'],
)]
#[IsGranted(AssociationVoter::MEMBER, subject: 'association')]
final readonly class AddEquipmentUnit
{
    public function __construct(
        private EquipmentRepository $equipmentRepository,
        private InventoryRepository $inventoryRepository,
        private EquipmentMaintenanceSection $maintenanceSection,
        private AddEquipmentUnitUseCase $addUnit,
        private FormFactoryInterface $formFactory,
        private UrlGeneratorInterface $urls,
        private Environment $twig,
    ) {
    }

    public function __invoke(Association $association, string $id, Request $request): Response
    {
        try {
            $equipment = $this->equipmentRepository->get($association->id, new EquipmentId($id));
        } catch (EquipmentException $e) {
            throw new NotFoundHttpException($e->getMessage(), $e);
        }
        if (ProcessingMode::Pooled !== $equipment->category->processingMode) {
            throw new NotFoundHttpException('Only a pooled equipment has identified units.');
        }

        $data = new EquipmentUnitData($equipment);
        $form = $this->formFactory->create(EquipmentUnitType::class, $data, [
            'attributes' => $equipment->category->attributes,
            'inherited_attribute_values' => $equipment->attributeValues,
        ])->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            \assert(null !== $data->label && null !== $data->state);
            ($this->addUnit)($association->id, $equipment->id, $data->label, $data->state, $data->priceAtArrival, $data->notes, $data->statusComment, $data->attributeValues);

            $session = $request->getSession();
            \assert($session instanceof FlashBagAwareSessionInterface);
            $session->getFlashBag()->add('success', 'equipment.flash.unit_added');

            return new RedirectResponse(
                $this->urls->generate('equipment_show', ['slug' => $association->slug->value, 'id' => (string) $equipment->id]),
                Response::HTTP_SEE_OTHER,
            );
        }

        return new Response(
            $this->twig->render('equipment/show.html.twig', [
                'association' => $association,
                'equipment' => $equipment,
                'unit_form' => $form->createView(),
                'inventories' => $this->inventoryRepository->listByEquipment($association->id, $equipment->id),
                'can_start_inventory' => Inventory::canStart($equipment),
                'maintenance' => $this->maintenanceSection->of($association, $equipment),
            ]),
            Response::HTTP_UNPROCESSABLE_ENTITY,
        );
    }
}
