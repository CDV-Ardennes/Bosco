<?php
declare(strict_types=1);

namespace App\Infrastructure\Mailer;

use App\Domain\Model\User;
use App\Domain\Service\MemberMailer;
use App\Infrastructure\Demo\DemoAssociation;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\AutowireDecorated;

/**
 * The demo association sends no email (ADR 0033).
 */
#[AsDecorator(MemberMailer::class)]
final readonly class DemoMemberMailer implements MemberMailer
{
    public function __construct(
        #[AutowireDecorated]
        private MemberMailer $inner,
        private DemoAssociation $demoAssociation,
    ) {
    }

    public function sendWelcome(User $member): void
    {
        if ($this->demoAssociation->isDemo($member->association)) {
            return;
        }

        $this->inner->sendWelcome($member);
    }
}
