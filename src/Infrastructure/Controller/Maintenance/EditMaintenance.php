<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Maintenance;

use App\Application\Maintenance\UpdateMaintenance;
use App\Domain\Exception\MaintenanceException;
use App\Domain\Model\Association;
use App\Domain\Repository\MaintenanceOperationRepository;
use App\Domain\Repository\MaintenanceRepository;
use App\Domain\Repository\UserRepository;
use App\Domain\ValueObject\Id\MaintenanceId;
use App\Infrastructure\Form\MaintenanceData;
use App\Infrastructure\Form\MaintenanceType;
use App\Infrastructure\Security\AssociationVoter;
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
 * Changes a maintenance: its date, performer and comment, and its operations. The admin can add and remove
 * operations, and at least one stays.
 */
#[Route(
    '/{slug}/maintenance/{id}/edit',
    name: 'maintenance_edit',
    requirements: ['slug' => Requirement::ASCII_SLUG, 'id' => Requirement::UUID],
    methods: ['GET', 'POST'],
)]
#[IsGranted(AssociationVoter::ADMIN, subject: 'association')]
final readonly class EditMaintenance
{
    public function __construct(
        private MaintenanceRepository $maintenanceRepository,
        private MaintenanceOperationRepository $maintenanceOperationRepository,
        private UserRepository $userRepository,
        private UpdateMaintenance $updateMaintenance,
        private FormFactoryInterface $formFactory,
        private UrlGeneratorInterface $urls,
        private TranslatorInterface $translator,
        private Environment $twig,
    ) {
    }

    public function __invoke(Association $association, string $id, Request $request): Response
    {
        try {
            $maintenance = $this->maintenanceRepository->get($association->id, new MaintenanceId($id));
        } catch (MaintenanceException $e) {
            throw new NotFoundHttpException($e->getMessage(), $e);
        }

        $data = MaintenanceData::fromMaintenance($maintenance);
        $form = $this->formFactory->create(MaintenanceType::class, $data, [
            'members' => $this->userRepository->listByAssociation($association->id),
        ])->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            \assert(null !== $data->date);

            try {
                $kept = [];
                $new = [];
                foreach ($data->filledOperations() as $row) {
                    if (null === $row->id || '' === $row->id) {
                        $new[] = $row->performedOperation();
                    } else {
                        $kept[$row->id] = $row->performedOperation();
                    }
                }
                ($this->updateMaintenance)($association->id, $maintenance->id, $data->date, $data->performer(), $data->comment, $kept, $new);

                $session = $request->getSession();
                \assert($session instanceof FlashBagAwareSessionInterface);
                $session->getFlashBag()->add('success', 'maintenance.flash.updated');

                return new RedirectResponse(
                    $this->urls->generate('equipment_show', ['slug' => $association->slug->value, 'id' => (string) $maintenance->equipment->id, '_fragment' => 'maintenance-title']),
                    Response::HTTP_SEE_OTHER,
                );
            } catch (MaintenanceException) {
                $form->addError(new FormError($this->translator->trans('maintenance.flash.refused')));
            }
        }

        return new Response(
            $this->twig->render('maintenance/edit.html.twig', [
                'association' => $association,
                'maintenance' => $maintenance,
                'names' => $this->maintenanceOperationRepository->listNames($association->id),
                'form' => $form->createView(),
            ]),
            $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK,
        );
    }
}
