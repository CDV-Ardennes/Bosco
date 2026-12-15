<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Maintenance;

use App\Application\Maintenance\DeleteMaintenance as DeleteMaintenanceUseCase;
use App\Domain\Exception\MaintenanceException;
use App\Domain\Model\Association;
use App\Domain\Repository\MaintenanceRepository;
use App\Domain\ValueObject\Id\MaintenanceId;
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
        private MaintenanceRepository $maintenanceRepository,
        private DeleteMaintenanceUseCase $deleteMaintenance,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function __invoke(Association $association, string $id, Request $request): Response
    {
        try {
            $equipmentId = (string) $this->maintenanceRepository->get($association->id, new MaintenanceId($id))->equipment->id;
            ($this->deleteMaintenance)($association->id, new MaintenanceId($id));
        } catch (MaintenanceException $e) {
            throw new NotFoundHttpException($e->getMessage(), $e);
        }

        $session = $request->getSession();
        \assert($session instanceof FlashBagAwareSessionInterface);
        $session->getFlashBag()->add('success', 'maintenance.flash.deleted');

        return new RedirectResponse(
            $this->urls->generate('equipment_show', ['slug' => $association->slug->value, 'id' => $equipmentId, '_fragment' => 'maintenance-title']),
            Response::HTTP_SEE_OTHER,
        );
    }
}
