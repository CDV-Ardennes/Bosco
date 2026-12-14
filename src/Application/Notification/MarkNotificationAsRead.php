<?php
declare(strict_types=1);

namespace App\Application\Notification;

use App\Domain\Exception\NotificationException;
use App\Domain\Model\Notification;
use App\Domain\Repository\NotificationRepository;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\NotificationId;

final readonly class MarkNotificationAsRead
{
    public function __construct(private NotificationRepository $notificationRepository)
    {
    }

    /**
     * @throws NotificationException when the notification does not exist or belongs to another association
     */
    public function __invoke(AssociationId $associationId, NotificationId $id): Notification
    {
        $notification = $this->notificationRepository->get($associationId, $id);
        $notification->markAsRead();
        $this->notificationRepository->save($notification);

        return $notification;
    }
}
