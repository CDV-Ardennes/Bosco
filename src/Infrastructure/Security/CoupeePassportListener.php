<?php
declare(strict_types=1);

namespace App\Infrastructure\Security;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Exception\AccountStatusException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Event\CheckPassportEvent;

/**
 * Checks a login with Coupée (ADR 0034). The email claim finds the local user, so Coupée must have verified it.
 * Symfony hides a missing user behind "Invalid credentials": a person who logged in to Coupée learns that Bosco has no
 * account for their email instead. It runs before the UserCheckerListener of Symfony (priority 256), which loads the
 * user first. For the same reason, it runs the user checker itself, so that the member of a deactivated association
 * (ADR 0035) gets the same failure page.
 *
 * A refused person is still logged in to Coupée, which would log the same account in again. The ID token of the
 * attempt stays in the session, so that SwitchCoupeeAccount can end the session of Coupée.
 */
#[AsEventListener(priority: 512)]
final readonly class CoupeePassportListener
{
    public const string REFUSED_ID_TOKEN = 'coupee_refused_id_token';

    public function __construct(
        private RequestStack $requestStack,
        #[Autowire(service: ActiveAssociationUserChecker::class)]
        private UserCheckerInterface $userChecker,
    ) {
    }

    public function __invoke(CheckPassportEvent $event): void
    {
        $passport = $event->getPassport();
        $tokenData = $passport->getAttribute('oidc_token_data');
        $badge = $passport->getBadge(UserBadge::class);
        if (!\is_array($tokenData) || !$badge instanceof UserBadge) {
            return;
        }

        if (true !== ($badge->getAttributes()['email_verified'] ?? null)) {
            $this->refuse($tokenData, 'login_failed.email_not_verified');
        }

        try {
            $this->userChecker->checkPreAuth($badge->getUser());
        } catch (UserNotFoundException) {
            $this->refuse($tokenData, 'login_failed.no_account');
        } catch (AccountStatusException $e) {
            $this->refuse($tokenData, $e->getMessageKey());
        }
    }

    /**
     * @param array<mixed> $tokenData
     */
    private function refuse(array $tokenData, string $reason): never
    {
        if (\is_string($tokenData['id_token'] ?? null)) {
            $this->requestStack->getSession()->set(self::REFUSED_ID_TOKEN, $tokenData['id_token']);
        }

        throw new CustomUserMessageAuthenticationException($reason);
    }
}
