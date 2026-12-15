<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Maintenance;

use App\Domain\Model\Association;
use App\Domain\Repository\MaintenanceRepository;
use App\Infrastructure\Security\AssociationVoter;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Twig\Environment;

/**
 * Every maintenance of the association, the latest first, one page at a time (ADR 0019).
 */
#[Route('/{slug}/maintenance/historique', name: 'maintenance_history', requirements: ['slug' => Requirement::ASCII_SLUG], methods: ['GET'])]
#[IsGranted(AssociationVoter::ADMIN, subject: 'association')]
final readonly class ListMaintenances
{
    public const int MAX_PER_PAGE = 25;

    public function __construct(
        private MaintenanceRepository $maintenanceRepository,
        private Environment $twig,
    ) {
    }

    public function __invoke(Association $association, #[MapQueryParameter] int $page = 1): Response
    {
        return new Response($this->twig->render('maintenance/history.html.twig', [
            'association' => $association,
            'pager' => $this->maintenanceRepository->paginate($association->id, null, $page, self::MAX_PER_PAGE),
        ]));
    }
}
