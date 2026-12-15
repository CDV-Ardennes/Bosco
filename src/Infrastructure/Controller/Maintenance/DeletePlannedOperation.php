<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Maintenance;

use App\Application\Maintenance\DeletePlannedOperation as DeletePlannedOperationUseCase;
use App\Domain\Exception\MaintenanceException;
use App\Domain\Model\Association;
use App\Domain\Repository\MaintenanceOperationRepository;
use App\Domain\ValueObject\Id\MaintenanceOperationId;
use App\Infrastructure\Security\AssociationVoter;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route(
    '/{slug}/maintenance/operations/{id}/delete',
    name: 'maintenance_operation_delete',
    requirements: ['slug' => Requirement::ASCII_SLUG, 'id' => Requirement::UUID],
    methods: ['POST'],
)]
#[IsGranted(AssociationVoter::ADMIN, subject: 'association')]
#[IsCsrfTokenValid('submit')]
final readonly class DeletePlannedOperation
{
    public function __construct(
        private MaintenanceOperationRepository $maintenanceOperationRepository,
        private DeletePlannedOperationUseCase $deletePlannedOperation,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function __invoke(Association $association, string $id, Request $request): Response
    {
        try {
            $equipmentId = (string) $this->maintenanceOperationRepository->get($association->id, new MaintenanceOperationId($id))->equipment->id;
            ($this->deletePlannedOperation)($association->id, new MaintenanceOperationId($id));
        } catch (MaintenanceException $e) {
            throw new NotFoundHttpException($e->getMessage(), $e);
        }

        $session = $request->getSession();
        \assert($session instanceof FlashBagAwareSessionInterface);
        $session->getFlashBag()->add('success', 'maintenance.flash.operation_deleted');

        return new RedirectResponse(
            $this->urls->generate('equipment_show', ['slug' => $association->slug->value, 'id' => $equipmentId, '_fragment' => 'maintenance-title']),
            Response::HTTP_SEE_OTHER,
        );
    }
}
