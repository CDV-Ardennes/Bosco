<?php
declare(strict_types=1);

namespace App\Application\Notification;

use App\Domain\Exception\NotificationException;
use App\Domain\Model\Notification;
use App\Domain\Repository\NotificationRepository;
use App\Domain\Service\LiveUpdatePublisher;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\NotificationId;

final readonly class MarkNotificationAsRead
{
    public function __construct(
        private NotificationRepository $notificationRepository,
        private LiveUpdatePublisher $liveUpdatePublisher,
    ) {
    }

    /**
     * @throws NotificationException when the notification does not exist or belongs to another association
     */
    public function __invoke(AssociationId $associationId, NotificationId $id): Notification
    {
        $notification = $this->notificationRepository->get($associationId, $id);
        if ($notification->isRead()) {
            return $notification;
        }

        $notification->markAsRead();
        $this->notificationRepository->save($notification);
        // The read state belongs to the association: the counts of the other admins go down.
        $this->liveUpdatePublisher->notificationsChanged($associationId, LiveUpdatePublisher::NOTIFICATION_READ, $notification->id);

        return $notification;
    }
}
