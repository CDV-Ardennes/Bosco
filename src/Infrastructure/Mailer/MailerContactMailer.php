<?php
declare(strict_types=1);

namespace App\Infrastructure\Mailer;

use App\Domain\Service\ContactMailer;
use App\Domain\ValueObject\ContactMessage;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Sends a message of the contact form to the address of CONTACT_EMAIL (ADR 0031). A reply goes to the sender, through
 * the Reply-To header. The From header is the global MAILER_FROM.
 */
#[AsAlias(ContactMailer::class)]
final readonly class MailerContactMailer implements ContactMailer
{
    public function __construct(
        private MailerInterface $mailer,
        private TranslatorInterface $translator,
        #[Autowire(env: 'CONTACT_EMAIL')]
        private string $contactEmail,
    ) {
    }

    public function send(ContactMessage $message): void
    {
        $this->mailer->send(
            new TemplatedEmail()
                ->to($this->contactEmail)
                ->replyTo($message->email->value)
                ->subject($this->translator->trans('contact.email.title', [
                    '%subject%' => $this->translator->trans('contact.subject.'.$message->subject->value),
                    '%sender%' => $message->association ?? $message->name,
                ]))
                ->htmlTemplate('email/contact.html.twig')
                ->textTemplate('email/contact.txt.twig')
                ->context(['message' => $message]),
        );
    }
}
