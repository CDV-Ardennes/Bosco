<?php
declare(strict_types=1);

namespace App\Application\Notification;

use App\Domain\Repository\NotificationRepository;
use App\Domain\ValueObject\Id\AssociationId;
use Symfony\Component\Clock\Clock;

final readonly class MarkAllNotificationsAsRead
{
    public function __construct(private NotificationRepository $notificationRepository)
    {
    }

    public function __invoke(AssociationId $associationId): void
    {
        $this->notificationRepository->markAllAsRead($associationId, Clock::get()->now());
    }
}
