<?php
declare(strict_types=1);

namespace App\Infrastructure\Notifier;

use App\Domain\Model\Notification;
use App\Domain\Service\NotificationMailer;
use App\Infrastructure\Demo\DemoAssociation;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\AutowireDecorated;

/**
 * The demo association sends no email (ADR 0032): its notifications are shown in Bosco only.
 */
#[AsDecorator(NotificationMailer::class)]
final readonly class DemoNotificationMailer implements NotificationMailer
{
    public function __construct(
        #[AutowireDecorated]
        private NotificationMailer $inner,
        private DemoAssociation $demoAssociation,
    ) {
    }

    public function sendToAdmins(Notification $notification): void
    {
        if ($this->demoAssociation->isDemo($notification->association)) {
            return;
        }

        $this->inner->sendToAdmins($notification);
    }
}
