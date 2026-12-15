<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Dashboard;

use App\Domain\Model\Association;
use App\Domain\Repository\CategoryRepository;
use App\Domain\Repository\InventoryRepository;
use App\Domain\Repository\MaintenanceOperationRepository;
use App\Domain\Repository\NotificationRepository;
use App\Infrastructure\Security\AssociationVoter;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Twig\Environment;

#[Route('/{slug}/tableau-de-bord', name: 'association_dashboard', requirements: ['slug' => Requirement::ASCII_SLUG], methods: ['GET'])]
#[IsGranted(AssociationVoter::MEMBER, subject: 'association')]
final readonly class ShowDashboard
{
    public const int PLANNED_MAINTENANCE_LIMIT = 5;

    public function __construct(
        private CategoryRepository $categoryRepository,
        private InventoryRepository $inventoryRepository,
        private NotificationRepository $notificationRepository,
        private MaintenanceOperationRepository $maintenanceOperationRepository,
        private AuthorizationCheckerInterface $authorizationChecker,
        private ClockInterface $clock,
        private Environment $twig,
    ) {
    }

    public function __invoke(Association $association): Response
    {
        $isAdmin = $this->authorizationChecker->isGranted(AssociationVoter::ADMIN, $association);

        return new Response($this->twig->render('dashboard/show.html.twig', [
            'association' => $association,
            'categories' => $this->categoryRepository->listByAssociation($association->id),
            'sessions' => $this->inventoryRepository->listInProgressByAssociation($association->id),
            'today' => $this->clock->now(),
            // Null for a member who is not an admin: the notifications are for the admins only (ADR 0020).
            'unread_notifications' => $isAdmin ? $this->notificationRepository->countUnread($association->id) : null,
            // Null for a member who is not an admin: the maintenance is for the admins only (ADR 0026).
            'planned_maintenance' => $isAdmin ? $this->maintenanceOperationRepository->listNextPlanned($association->id, self::PLANNED_MAINTENANCE_LIMIT) : null,
        ]));
    }
}
