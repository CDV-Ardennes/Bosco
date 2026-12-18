<?php
declare(strict_types=1);

namespace App\Infrastructure\Security;

use App\Application\Member\RecordLogin;
use App\Domain\Model\User;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

/**
 * Copies the names of the Coupée account to the user at each login with Coupée, and records the date (ADR 0034). The
 * claims are the attributes of the UserBadge. The login to the demo and the dev login don't go through Coupée: they
 * have no token data and change nothing.
 */
#[AsEventListener]
final readonly class RecordCoupeeLoginListener
{
    public function __construct(private RecordLogin $recordLogin)
    {
    }

    public function __invoke(LoginSuccessEvent $event): void
    {
        $passport = $event->getPassport();
        $user = $event->getUser();
        $badge = $passport->getBadge(UserBadge::class);
        if (!\is_array($passport->getAttribute('oidc_token_data')) || !$user instanceof User || !$badge instanceof UserBadge) {
            return;
        }

        $claims = $badge->getAttributes() ?? [];
        ($this->recordLogin)(
            $user,
            \is_string($claims['given_name'] ?? null) ? $claims['given_name'] : null,
            \is_string($claims['family_name'] ?? null) ? $claims['family_name'] : null,
        );
    }
}
