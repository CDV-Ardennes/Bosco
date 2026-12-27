<?php
declare(strict_types=1);

namespace App\Infrastructure\Twig;

use App\Domain\Model\Association;
use App\Domain\Model\Inventory;
use App\Domain\Model\User;
use App\Domain\Repository\NotificationRepository;
use App\Infrastructure\Mercure\Topics;
use App\Infrastructure\Security\AssociationVoter;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Twig\Attribute\AsTwigFunction;

/**
 * The topics that a page subscribes to, and the grants of the cookie that the layout sets (ADR 0022).
 */
final readonly class LiveUpdates
{
    public function __construct(
        private Topics $topics,
        private NotificationRepository $notificationRepository,
        private AuthorizationCheckerInterface $authorizationChecker,
    ) {
    }

    /**
     * @return array{exact: list<string>, urlpattern: list<string>}
     */
    #[AsTwigFunction('live_grants')]
    public function grants(Association $association, User $user): array
    {
        return $this->topics->grants(
            $association->id,
            $user->id,
            admin: $this->authorizationChecker->isGranted(AssociationVoter::ADMIN, $association),
            chat: !$this->authorizationChecker->isGranted('IS_IMPERSONATOR'),
        );
    }

    #[AsTwigFunction('live_topic_inventories')]
    public function inventories(Association $association): string
    {
        return $this->topics->inventories($association->id);
    }

    #[AsTwigFunction('live_topic_inventory')]
    public function inventory(Inventory $inventory): string
    {
        return $this->topics->inventory($inventory->association->id, $inventory->id);
    }

    #[AsTwigFunction('live_topic_chat')]
    public function chat(User $user): ?string
    {
        return null !== $user->association ? $this->topics->chat($user->association->id, $user->id) : null;
    }

    #[AsTwigFunction('live_topic_notifications')]
    public function notifications(Association $association): string
    {
        return $this->topics->notifications($association->id);
    }

    /**
     * The sidebar shows it to the admins on every page (ADR 0020).
     */
    #[AsTwigFunction('unread_notification_count')]
    public function unreadNotificationCount(Association $association): int
    {
        return $this->notificationRepository->countUnread($association->id);
    }
}
