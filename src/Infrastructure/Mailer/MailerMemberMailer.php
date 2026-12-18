<?php
declare(strict_types=1);

namespace App\Infrastructure\Mailer;

use App\Domain\Model\User;
use App\Domain\Service\MemberMailer;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Sends the welcome email of a new member, with the link to the login with Coupée (ADR 0034). The From header is the
 * global MAILER_FROM.
 */
#[AsAlias(MemberMailer::class)]
final readonly class MailerMemberMailer implements MemberMailer
{
    public function __construct(
        private MailerInterface $mailer,
        private TranslatorInterface $translator,
    ) {
    }

    public function sendWelcome(User $member): void
    {
        if (null === $member->association) {
            throw new \LogicException('A welcome email needs a member of an association.');
        }

        $this->mailer->send(
            new TemplatedEmail()
                ->to($member->email->value)
                ->subject($this->translator->trans('member.email.subject', ['%association%' => $member->association->name]))
                ->htmlTemplate('email/welcome.html.twig')
                ->textTemplate('email/welcome.txt.twig')
                ->context(['member' => $member, 'association' => $member->association]),
        );
    }
}
