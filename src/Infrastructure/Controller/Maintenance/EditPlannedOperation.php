<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Maintenance;

use App\Application\Maintenance\UpdatePlannedOperation;
use App\Domain\Exception\MaintenanceException;
use App\Domain\Model\Association;
use App\Domain\Repository\MaintenanceOperationRepository;
use App\Domain\ValueObject\Id\MaintenanceOperationId;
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
 * Changes the name, the date and the note of a planned operation. An operation of a maintenance is changed with its
 * maintenance.
 */
#[Route(
    '/{slug}/maintenance/operations/{id}/edit',
    name: 'maintenance_operation_edit',
    requirements: ['slug' => Requirement::ASCII_SLUG, 'id' => Requirement::UUID],
    methods: ['GET', 'POST'],
)]
#[IsGranted(AssociationVoter::ADMIN, subject: 'association')]
final readonly class EditPlannedOperation
{
    public function __construct(
        private MaintenanceOperationRepository $maintenanceOperationRepository,
        private UpdatePlannedOperation $updatePlannedOperation,
        private FormFactoryInterface $formFactory,
        private UrlGeneratorInterface $urls,
        private Environment $twig,
    ) {
    }

    public function __invoke(Association $association, string $id, Request $request): Response
    {
        try {
            $operation = $this->maintenanceOperationRepository->get($association->id, new MaintenanceOperationId($id));
        } catch (MaintenanceException $e) {
            throw new NotFoundHttpException($e->getMessage(), $e);
        }
        if (!$operation->isPlanned()) {
            throw new NotFoundHttpException('The operation is part of a maintenance.');
        }

        $data = PlannedOperationData::fromOperation($operation);
        $form = $this->formFactory->create(PlannedOperationType::class, $data)->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            \assert(null !== $data->name && null !== $data->date);
            ($this->updatePlannedOperation)($association->id, $operation->id, $data->name, $data->date, $data->note);

            $session = $request->getSession();
            \assert($session instanceof FlashBagAwareSessionInterface);
            $session->getFlashBag()->add('success', 'maintenance.flash.operation_updated');

            return new RedirectResponse(
                $this->urls->generate('equipment_show', ['slug' => $association->slug->value, 'id' => (string) $operation->equipment->id, '_fragment' => 'maintenance-title']),
                Response::HTTP_SEE_OTHER,
            );
        }

        return new Response(
            $this->twig->render('maintenance/plan.html.twig', [
                'association' => $association,
                'equipment' => $operation->equipment,
                'unit' => $operation->unit,
                'operation' => $operation,
                'names' => $this->maintenanceOperationRepository->listNames($association->id),
                'form' => $form->createView(),
            ]),
            $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK,
        );
    }
}
