<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Maintenance;

use App\Domain\Model\Association;
use App\Domain\Repository\MaintenanceOperationRepository;
use App\Infrastructure\Security\AssociationVoter;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Twig\Environment;

/**
 * The maintenance page: the planned operations with the nearest dates, and the latest done operations (ADR 0026).
 */
#[Route('/{slug}/maintenance', name: 'maintenance_index', requirements: ['slug' => Requirement::ASCII_SLUG], methods: ['GET'])]
#[IsGranted(AssociationVoter::ADMIN, subject: 'association')]
final readonly class ShowMaintenance
{
    public const int LIMIT = 10;

    public function __construct(
        private MaintenanceOperationRepository $maintenanceOperationRepository,
        private ClockInterface $clock,
        private Environment $twig,
    ) {
    }

    public function __invoke(Association $association): Response
    {
        return new Response($this->twig->render('maintenance/index.html.twig', [
            'association' => $association,
            'planned' => $this->maintenanceOperationRepository->listNextPlanned($association->id, self::LIMIT),
            'done' => $this->maintenanceOperationRepository->listLatestDone($association->id, self::LIMIT),
            'today' => $this->clock->now(),
        ]));
    }
}
