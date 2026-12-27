<?php
declare(strict_types=1);

namespace App\Infrastructure\Security;

use App\Domain\Model\Association;
use App\Domain\Model\User;
use App\Infrastructure\Demo\DemoAssociation;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Grants the changes of an association, or of a user, to the super admins, except in the demo, which is reset every
 * night (ADR 0033, ADR 0035). A super admin still sees the demo.
 *
 * The switch_user listener of the firewall asks for IMPERSONATE with the user to impersonate (ADR 0036).
 *
 * @extends Voter<self::MANAGE_ASSOCIATION|self::ADD_MEMBER|self::MANAGE_USER|self::IMPERSONATE, Association|User>
 */
final class PlatformVoter extends Voter
{
    public const string MANAGE_ASSOCIATION = 'PLATFORM_ASSOCIATION_MANAGE';
    /** A deactivated association gets no new member: they could not log in. */
    public const string ADD_MEMBER = 'PLATFORM_MEMBER_ADD';
    public const string MANAGE_USER = 'PLATFORM_USER_MANAGE';
    /** Refuses a super admin too: they have no association. */
    public const string IMPERSONATE = 'PLATFORM_USER_IMPERSONATE';

    public function __construct(private readonly DemoAssociation $demoAssociation)
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return match ($attribute) {
            self::MANAGE_ASSOCIATION, self::ADD_MEMBER => $subject instanceof Association,
            self::MANAGE_USER, self::IMPERSONATE => $subject instanceof User,
            default => false,
        };
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        $association = $subject instanceof User ? $subject->association : $subject;

        return $user instanceof User
            && $user->isSuperAdmin()
            && !$this->demoAssociation->isDemo($association)
            && (!\in_array($attribute, [self::ADD_MEMBER, self::IMPERSONATE], true) || true === $association?->isActive());
    }
}
