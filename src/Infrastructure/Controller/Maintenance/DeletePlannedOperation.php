<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Maintenance;

use App\Application\Maintenance\DeletePlannedOperation as DeletePlannedOperationUseCase;
use App\Domain\Exception\MaintenanceException;
use App\Domain\Model\Association;
use App\Domain\Model\MaintenanceOperation;
use App\Infrastructure\Controller\Flash;
use App\Infrastructure\Security\AssociationVoter;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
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
        private Flash $flash,
        private DeletePlannedOperationUseCase $deletePlannedOperation,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function __invoke(Association $association, MaintenanceOperation $operation): Response
    {
        try {
            ($this->deletePlannedOperation)($association->id, $operation->id);
        } catch (MaintenanceException $e) {
            throw new NotFoundHttpException($e->getMessage(), $e);
        }

        $this->flash->success('maintenance.flash.operation_deleted');

        return new RedirectResponse(
            $this->urls->generate('equipment_show', ['slug' => $association->slug->value, 'id' => (string) $operation->equipment->id, '_fragment' => 'maintenance-title']),
            Response::HTTP_SEE_OTHER,
        );
    }
}
