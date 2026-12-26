<?php
declare(strict_types=1);

namespace App\Infrastructure\Security;

use App\Domain\Model\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Refuses the members of a deactivated association (ADR 0035): at the login, at each request of an open session
 * (user_checker_on_refresh), and for the access tokens and the chatbot on the MCP firewall. A super admin has no
 * association.
 */
final readonly class ActiveAssociationUserChecker implements UserCheckerInterface
{
    public function checkPreAuth(UserInterface $user): void
    {
        if ($user instanceof User && false === $user->association?->isActive()) {
            throw new CustomUserMessageAccountStatusException('login_failed.association_deactivated');
        }
    }

    public function checkPostAuth(UserInterface $user, ?TokenInterface $token = null): void
    {
    }
}
