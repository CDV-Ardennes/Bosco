<?php
declare(strict_types=1);

namespace App\Infrastructure\Security;

use App\Domain\Model\Association;
use App\Domain\Model\PersonalAccessToken;
use App\Domain\Model\Role;
use App\Domain\Model\User;
use App\Infrastructure\Demo\DemoAssociation;
use Symfony\Component\Security\Core\Authentication\Token\SwitchUserToken;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Grants the creation of a personal access token to the members of an association, except in the demo (ADR 0033) and
 * during an impersonation, because the token would still work after it (ADR 0036). Grants the revocation of a token to
 * its owner and to the admins of its association (ADR 0021).
 *
 * @extends Voter<self::CREATE|self::REVOKE, Association|PersonalAccessToken>
 */
final class PersonalAccessTokenVoter extends Voter
{
    public const string CREATE = 'PERSONAL_ACCESS_TOKEN_CREATE';
    public const string REVOKE = 'PERSONAL_ACCESS_TOKEN_REVOKE';

    public function __construct(private readonly DemoAssociation $demoAssociation)
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return (self::CREATE === $attribute && $subject instanceof Association)
            || (self::REVOKE === $attribute && $subject instanceof PersonalAccessToken);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        if ($subject instanceof Association) {
            return $user instanceof User
                && $user->isMemberOf($subject)
                && !$token instanceof SwitchUserToken
                && !$this->demoAssociation->isDemo($subject);
        }

        if (!$user instanceof User || !$user->isMemberOf($subject->association)) {
            return false;
        }

        return (string) $user->id === (string) $subject->user->id || Role::AssociationAdmin === $user->role;
    }
}
