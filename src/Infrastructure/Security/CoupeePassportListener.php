<?php
declare(strict_types=1);

namespace App\Infrastructure\Security;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Event\CheckPassportEvent;

/**
 * Checks a login with Coupée (ADR 0034). The email claim finds the local user, so Coupée must have verified it.
 * Symfony hides a missing user behind "Invalid credentials": a person who logged in to Coupée learns that Bosco has no
 * account for their email instead. It runs before the UserCheckerListener of Symfony (priority 256), which loads the
 * user first.
 */
#[AsEventListener(priority: 512)]
final readonly class CoupeePassportListener
{
    public function __invoke(CheckPassportEvent $event): void
    {
        $passport = $event->getPassport();
        $badge = $passport->getBadge(UserBadge::class);
        if (null === $passport->getAttribute('oidc_token_data') || !$badge instanceof UserBadge) {
            return;
        }

        if (true !== ($badge->getAttributes()['email_verified'] ?? null)) {
            throw new CustomUserMessageAuthenticationException('login_failed.email_not_verified');
        }

        try {
            $badge->getUser();
        } catch (UserNotFoundException) {
            throw new CustomUserMessageAuthenticationException('login_failed.no_account');
        }
    }
}
