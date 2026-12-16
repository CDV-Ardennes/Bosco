<?php
declare(strict_types=1);

namespace App\Application\Contact;

use App\Domain\Model\ContactSubject;
use App\Domain\Service\ContactMailer;
use App\Domain\ValueObject\ContactMessage;
use App\Domain\ValueObject\Email;
use Psr\Clock\ClockInterface;

/**
 * Sends a message of the contact form to the team of Bosco (ADR 0031). Nothing is stored.
 */
final readonly class SendContactMessage
{
    public function __construct(
        private ContactMailer $contactMailer,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(string $name, Email $email, ContactSubject $subject, ?string $association, string $message): void
    {
        $this->contactMailer->send(new ContactMessage($name, $email, $subject, $association, $message, $this->clock->now()));
    }
}
