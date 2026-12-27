<?php
declare(strict_types=1);

namespace App\Infrastructure\Security;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Security\Core\Authentication\Token\SwitchUserToken;
use Symfony\Component\Security\Http\Event\LogoutEvent;

/**
 * Lets a logout during an impersonation end the session of Coupée too (ADR 0036). OidcEndSessionListener of Symfony
 * (priority 65) reads the ID token from the token of the session, but a SwitchUserToken keeps it in its original token.
 */
#[AsEventListener(priority: 128)]
final readonly class ImpersonationLogoutListener
{
    private const string ID_TOKEN = 'oidc_id_token';

    public function __invoke(LogoutEvent $event): void
    {
        $token = $event->getToken();
        if ($token instanceof SwitchUserToken && $token->getOriginalToken()->hasAttribute(self::ID_TOKEN)) {
            $token->setAttribute(self::ID_TOKEN, $token->getOriginalToken()->getAttribute(self::ID_TOKEN));
        }
    }
}
