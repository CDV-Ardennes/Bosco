<?php
declare(strict_types=1);

namespace App\Application\Notification;

use App\Domain\Model\Notification;
use App\Domain\Notification\AssociationNotificationPayload;
use App\Domain\Repository\NotificationRepository;
use App\Domain\Service\LiveUpdatePublisher;
use App\Domain\Service\NotificationMailer;
use Psr\Log\LoggerInterface;

/**
 * The single entry point that notifies the admins of an association (ADR 0020): stores the notification, tells the
 * open pages of the admins (ADR 0022), then sends it by email when the payload asks for it.
 *
 * The callers call it after their own change is saved. A failure here is logged and never thrown, so that the change
 * of the caller stays a success: the notification is lost, or stored without its email.
 */
final readonly class NotifyAssociation
{
    public function __construct(
        private NotificationRepository $notificationRepository,
        private NotificationMailer $notificationMailer,
        private LiveUpdatePublisher $liveUpdatePublisher,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(AssociationNotificationPayload $payload): ?Notification
    {
        $notification = Notification::notify($payload);

        try {
            $this->notificationRepository->save($notification);
        } catch (\Throwable $e) {
            $this->logger->error('The notification "{title}" of association "{association}" cannot be saved.', [
                'title' => $notification->title,
                'association' => (string) $notification->association->id,
                'exception' => $e,
            ]);

            return null;
        }

        $this->liveUpdatePublisher->notificationsChanged($notification->association->id, LiveUpdatePublisher::NOTIFICATION_CREATED, $notification->id);

        if ($payload->shouldSendEmail()) {
            try {
                $this->notificationMailer->sendToAdmins($notification);
            } catch (\Throwable $e) {
                $this->logger->error('The notification "{id}" cannot be sent by email.', [
                    'id' => (string) $notification->id,
                    'exception' => $e,
                ]);
            }
        }

        return $notification;
    }
}
