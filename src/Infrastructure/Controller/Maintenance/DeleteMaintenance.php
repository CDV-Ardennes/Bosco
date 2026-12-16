<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Maintenance;

use App\Application\Maintenance\DeleteMaintenance as DeleteMaintenanceUseCase;
use App\Domain\Model\Association;
use App\Domain\Model\Maintenance;
use App\Infrastructure\Controller\Flash;
use App\Infrastructure\Security\AssociationVoter;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Deletes a maintenance and all its operations.
 */
#[Route(
    '/{slug}/maintenance/{id}/delete',
    name: 'maintenance_delete',
    requirements: ['slug' => Requirement::ASCII_SLUG, 'id' => Requirement::UUID],
    methods: ['POST'],
)]
#[IsGranted(AssociationVoter::ADMIN, subject: 'association')]
#[IsCsrfTokenValid('submit')]
final readonly class DeleteMaintenance
{
    public function __construct(
        private Flash $flash,
        private DeleteMaintenanceUseCase $deleteMaintenance,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function __invoke(Association $association, Maintenance $maintenance): Response
    {
        ($this->deleteMaintenance)($association->id, $maintenance->id);

        $this->flash->success('maintenance.flash.deleted');

        return new RedirectResponse(
            $this->urls->generate('equipment_show', ['slug' => $association->slug->value, 'id' => (string) $maintenance->equipment->id, '_fragment' => 'maintenance-title']),
            Response::HTTP_SEE_OTHER,
        );
    }
}
