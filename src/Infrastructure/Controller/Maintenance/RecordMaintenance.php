<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Maintenance;

use App\Application\Maintenance\RecordMaintenance as RecordMaintenanceUseCase;
use App\Domain\Exception\EquipmentException;
use App\Domain\Exception\MaintenanceException;
use App\Domain\Model\Association;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\Repository\MaintenanceOperationRepository;
use App\Domain\Repository\UserRepository;
use App\Domain\ValueObject\Id\EquipmentId;
use App\Domain\ValueObject\Id\EquipmentUnitId;
use App\Infrastructure\Form\MaintenanceData;
use App\Infrastructure\Form\MaintenanceOperationData;
use App\Infrastructure\Form\MaintenanceType;
use App\Infrastructure\Form\PlannedOperationRowData;
use App\Infrastructure\Security\AssociationVoter;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Form\FormError;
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
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/**
 * Records a maintenance of an equipment, or of a unit of a pooled equipment: the admin ticks the planned operations
 * of the item that were done, and adds the operations that were not planned (ADR 0026).
 */
#[Route(
    '/{slug}/materiel/{id}/maintenance/new',
    name: 'maintenance_new',
    requirements: ['slug' => Requirement::ASCII_SLUG, 'id' => Requirement::UUID],
    methods: ['GET', 'POST'],
)]
#[Route(
    '/{slug}/materiel/{id}/units/{unitId}/maintenance/new',
    name: 'maintenance_unit_new',
    requirements: ['slug' => Requirement::ASCII_SLUG, 'id' => Requirement::UUID, 'unitId' => Requirement::UUID],
    methods: ['GET', 'POST'],
)]
#[IsGranted(AssociationVoter::ADMIN, subject: 'association')]
final readonly class RecordMaintenance
{
    public function __construct(
        private EquipmentRepository $equipmentRepository,
        private MaintenanceOperationRepository $maintenanceOperationRepository,
        private UserRepository $userRepository,
        private RecordMaintenanceUseCase $recordMaintenance,
        private FormFactoryInterface $formFactory,
        private UrlGeneratorInterface $urls,
        private TranslatorInterface $translator,
        private ClockInterface $clock,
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

        $today = $this->clock->now()->setTime(0, 0);
        $data = new MaintenanceData();
        $data->date = $today;
        // One empty row, so that the form takes an extra operation without JavaScript. An empty row is ignored.
        $data->operations = [new MaintenanceOperationData()];
        $data->plannedOperations = array_map(
            static fn ($operation): PlannedOperationRowData => new PlannedOperationRowData($operation),
            $this->maintenanceOperationRepository->listPlannedForItem($association->id, $equipment->id, $unit?->id),
        );
        $form = $this->formFactory->create(MaintenanceType::class, $data, [
            'members' => $this->userRepository->listByAssociation($association->id),
            'planned_operations' => [] !== $data->plannedOperations,
        ])->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $planned = [];
            foreach ($data->doneOperations() as $row) {
                $planned[(string) $row->operation->id] = ['remark' => $row->remark, 'cost' => $row->cost];
            }

            try {
                ($this->recordMaintenance)(
                    $association->id,
                    $equipment->id,
                    $unit?->id,
                    $data->date,
                    $data->performer(),
                    $data->comment,
                    $planned,
                    array_map(static fn (MaintenanceOperationData $row) => $row->performedOperation(), $data->filledOperations()),
                );

                $session = $request->getSession();
                \assert($session instanceof FlashBagAwareSessionInterface);
                $session->getFlashBag()->add('success', 'maintenance.flash.recorded');

                return new RedirectResponse(
                    $this->urls->generate('equipment_show', ['slug' => $association->slug->value, 'id' => $id, '_fragment' => 'maintenance-title']),
                    Response::HTTP_SEE_OTHER,
                );
            } catch (MaintenanceException) {
                $form->addError(new FormError($this->translator->trans('maintenance.flash.refused')));
            }
        }

        return new Response(
            $this->twig->render('maintenance/record.html.twig', [
                'association' => $association,
                'equipment' => $equipment,
                'unit' => $unit,
                'names' => $this->maintenanceOperationRepository->listNames($association->id),
                'today' => $today,
                'form' => $form->createView(),
            ]),
            $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK,
        );
    }
}
