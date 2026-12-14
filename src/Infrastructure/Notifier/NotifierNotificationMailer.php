<?php
declare(strict_types=1);

namespace App\Infrastructure\Notifier;

use App\Domain\Model\Notification;
use App\Domain\Model\User;
use App\Domain\Repository\UserRepository;
use App\Domain\Service\NotificationMailer;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\Notifier\NotifierInterface;
use Symfony\Component\Notifier\Recipient\Recipient;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Sends a notification with Symfony Notifier, on the email channel, to each admin of its association (ADR 0020). Each
 * admin gets their own email, so the admins don't see the addresses of the others.
 */
#[AsAlias(NotificationMailer::class)]
final readonly class NotifierNotificationMailer implements NotificationMailer
{
    public function __construct(
        private UserRepository $userRepository,
        private NotifierInterface $notifier,
        private TranslatorInterface $translator,
    ) {
    }

    public function sendToAdmins(Notification $notification): void
    {
        $admins = $this->userRepository->listAdminsByAssociation($notification->association->id);
        if ([] === $admins) {
            return;
        }

        $subject = $this->translator->trans('notification.email.subject', [
            '%association%' => $notification->association->name,
            '%title%' => $this->translator->trans($notification->title, $notification->parameters),
        ]);

        $this->notifier->send(
            new AssociationEmailNotification($notification, $subject),
            ...array_map(static fn (User $admin): Recipient => new Recipient($admin->email->value), $admins),
        );
    }
}
