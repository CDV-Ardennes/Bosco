<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Maintenance;

use App\Application\Maintenance\PlanMaintenanceOperation as PlanMaintenanceOperationUseCase;
use App\Domain\Exception\EquipmentException;
use App\Domain\Exception\MaintenanceException;
use App\Domain\Model\Association;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\Repository\MaintenanceOperationRepository;
use App\Domain\ValueObject\Id\EquipmentId;
use App\Domain\ValueObject\Id\EquipmentUnitId;
use App\Infrastructure\Form\PlannedOperationData;
use App\Infrastructure\Form\PlannedOperationType;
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
 * Plans an operation on an equipment, or on a unit of a pooled equipment.
 */
#[Route(
    '/{slug}/materiel/{id}/maintenance/operations/new',
    name: 'maintenance_operation_new',
    requirements: ['slug' => Requirement::ASCII_SLUG, 'id' => Requirement::UUID],
    methods: ['GET', 'POST'],
)]
#[Route(
    '/{slug}/materiel/{id}/units/{unitId}/maintenance/operations/new',
    name: 'maintenance_unit_operation_new',
    requirements: ['slug' => Requirement::ASCII_SLUG, 'id' => Requirement::UUID, 'unitId' => Requirement::UUID],
    methods: ['GET', 'POST'],
)]
#[IsGranted(AssociationVoter::ADMIN, subject: 'association')]
final readonly class PlanMaintenanceOperation
{
    public function __construct(
        private EquipmentRepository $equipmentRepository,
        private MaintenanceOperationRepository $maintenanceOperationRepository,
        private PlanMaintenanceOperationUseCase $planOperation,
        private FormFactoryInterface $formFactory,
        private UrlGeneratorInterface $urls,
        private Environment $twig,
    ) {
    }

    public function __invoke(Association $association, string $id, Request $request, ?string $unitId = null): Response
    {
        try {
            $equipment = $this->equipmentRepository->get($association->id, new EquipmentId($id));
            $unit = null === $unitId ? null : $equipment->unit(new EquipmentUnitId($unitId));
        } catch (EquipmentException $e) {
            throw new NotFoundHttpException($e->getMessage(), $e);
        }

        $data = new PlannedOperationData();
        $form = $this->formFactory->create(PlannedOperationType::class, $data)->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            \assert(null !== $data->name && null !== $data->date);
            try {
                ($this->planOperation)($association->id, $equipment->id, $unit?->id, $data->name, $data->date, $data->note);
            } catch (MaintenanceException $e) {
                throw new NotFoundHttpException($e->getMessage(), $e);
            }

            $session = $request->getSession();
            \assert($session instanceof FlashBagAwareSessionInterface);
            $session->getFlashBag()->add('success', 'maintenance.flash.operation_planned');

            return new RedirectResponse(
                $this->urls->generate('equipment_show', ['slug' => $association->slug->value, 'id' => $id, '_fragment' => 'maintenance-title']),
                Response::HTTP_SEE_OTHER,
            );
        }

        return new Response(
            $this->twig->render('maintenance/plan.html.twig', [
                'association' => $association,
                'equipment' => $equipment,
                'unit' => $unit,
                'operation' => null,
                'names' => $this->maintenanceOperationRepository->listNames($association->id),
                'form' => $form->createView(),
            ]),
            $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK,
        );
    }
}
