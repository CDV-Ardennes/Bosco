<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Notification;

use App\Domain\Model\Association;
use App\Domain\Repository\NotificationRepository;
use App\Infrastructure\Security\AssociationVoter;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Twig\Environment;

/**
 * The notifications of the association, the most recent first (ADR 0020). Only its admins can open it.
 */
#[Route('/{slug}/notifications', name: 'notification_index', requirements: ['slug' => Requirement::ASCII_SLUG], methods: ['GET'])]
#[IsGranted(AssociationVoter::ADMIN, subject: 'association')]
final readonly class ListNotifications
{
    public const int MAX_PER_PAGE = 25;

    public function __construct(
        private NotificationRepository $notificationRepository,
        private Environment $twig,
    ) {
    }

    public function __invoke(Association $association, #[MapQueryParameter] int $page = 1): Response
    {
        return new Response($this->twig->render('notification/index.html.twig', [
            'association' => $association,
            'pager' => $this->notificationRepository->paginateByAssociation($association->id, $page, self::MAX_PER_PAGE),
            'unread' => $this->notificationRepository->countUnread($association->id),
        ]));
    }
}
