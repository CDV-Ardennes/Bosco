<?php
declare(strict_types=1);

namespace App\Infrastructure\Security;

use App\Application\Audit\RecordImpersonation;
use App\Domain\Model\User;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\SwitchUserToken;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Http\Event\LogoutEvent;
use Symfony\Component\Security\Http\Event\SwitchUserEvent;

/**
 * Records the start and the end of an impersonation (ADR 0036). A logout ends it too. Symfony dispatches both events
 * before it changes the token of the session: without its entry, an impersonation doesn't start.
 */
final readonly class RecordImpersonationListener
{
    public function __construct(
        private RecordImpersonation $recordImpersonation,
        private TokenStorageInterface $tokenStorage,
    ) {
    }

    #[AsEventListener]
    public function onSwitchUser(SwitchUserEvent $event): void
    {
        $users = self::users($event->getToken());
        if (null !== $users) {
            $this->recordImpersonation->started(...$users);

            return;
        }

        // At the end, the event carries the token of the super admin. The token storage still has the other one.
        $this->recordEnd($this->tokenStorage->getToken());
    }

    #[AsEventListener]
    public function onLogout(LogoutEvent $event): void
    {
        $this->recordEnd($event->getToken());
    }

    private function recordEnd(?TokenInterface $token): void
    {
        $users = self::users($token);
        if (null !== $users) {
            $this->recordImpersonation->ended(...$users);
        }
    }

    /**
     * @return array{User, User}|null the user and their impersonator
     */
    private static function users(?TokenInterface $token): ?array
    {
        if (!$token instanceof SwitchUserToken) {
            return null;
        }
        $user = $token->getUser();
        $impersonator = $token->getOriginalToken()->getUser();

        return $user instanceof User && $impersonator instanceof User ? [$user, $impersonator] : null;
    }
}
