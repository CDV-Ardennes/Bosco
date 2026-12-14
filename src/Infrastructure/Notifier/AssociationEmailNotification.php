<?php
declare(strict_types=1);

namespace App\Infrastructure\Notifier;

use App\Domain\Model\Notification as AssociationNotification;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Notifier\Message\EmailMessage;
use Symfony\Component\Notifier\Notification\EmailNotificationInterface;
use Symfony\Component\Notifier\Notification\Notification;
use Symfony\Component\Notifier\Recipient\EmailRecipientInterface;

/**
 * The email of a notification to an admin of the association (ADR 0020). It uses the templates of the application
 * instead of the NotificationEmail of Symfony, which needs the Inky and CSS inliner extensions of Twig.
 */
final class AssociationEmailNotification extends Notification implements EmailNotificationInterface
{
    public function __construct(private readonly AssociationNotification $notification, string $subject)
    {
        parent::__construct($subject, ['email']);
    }

    public function asEmailMessage(EmailRecipientInterface $recipient, ?string $transport = null): EmailMessage
    {
        return new EmailMessage(
            new TemplatedEmail()
                ->to($recipient->getEmail())
                ->subject($this->getSubject())
                ->htmlTemplate('email/notification.html.twig')
                ->textTemplate('email/notification.txt.twig')
                ->context(['notification' => $this->notification]),
        );
    }
}
