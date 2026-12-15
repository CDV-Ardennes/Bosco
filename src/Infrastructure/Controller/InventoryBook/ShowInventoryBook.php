<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\InventoryBook;

use App\Domain\InventoryBook\InventoryBook;
use App\Domain\Model\Association;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\Repository\MaintenanceOperationRepository;
use App\Domain\Repository\MaintenanceRepository;
use App\Infrastructure\Security\AssociationVoter;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Twig\Environment;

/**
 * The inventory book of the association, for print (issue #56). It shows the current values, which only the admins
 * see (ADR 0012).
 */
#[Route(
    '/{slug}/livret-inventaire',
    name: 'inventory_book',
    requirements: ['slug' => Requirement::ASCII_SLUG],
    methods: ['GET'],
)]
#[IsGranted(AssociationVoter::ADMIN, subject: 'association')]
final readonly class ShowInventoryBook
{
    private const int LATEST_MAINTENANCES = 3;

    public function __construct(
        private EquipmentRepository $equipmentRepository,
        private MaintenanceRepository $maintenanceRepository,
        private MaintenanceOperationRepository $maintenanceOperationRepository,
        private ClockInterface $clock,
        private Environment $twig,
    ) {
    }

    public function __invoke(Association $association): Response
    {
        return new Response($this->twig->render('inventory_book/show.html.twig', [
            'association' => $association,
            'book' => InventoryBook::of(
                $this->equipmentRepository->listForValuation($association->id),
                $this->maintenanceRepository->listLatestByEquipment($association->id, self::LATEST_MAINTENANCES),
                $this->maintenanceOperationRepository->listPlanned($association->id),
            ),
            'today' => $this->clock->now(),
        ]));
    }
}
