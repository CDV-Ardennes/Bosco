<?php
declare(strict_types=1);

namespace App\Infrastructure\Security;

use App\Domain\Model\PersonalAccessToken;
use App\Domain\Model\Role;
use App\Domain\Model\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Grants the revocation of a personal access token to its owner, and to the admins of its association (ADR 0021).
 *
 * @extends Voter<self::REVOKE, PersonalAccessToken>
 */
final class PersonalAccessTokenVoter extends Voter
{
    public const string REVOKE = 'PERSONAL_ACCESS_TOKEN_REVOKE';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::REVOKE === $attribute && $subject instanceof PersonalAccessToken;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User || null === $user->association || (string) $user->association->id !== (string) $subject->association->id) {
            return false;
        }

        return (string) $user->id === (string) $subject->user->id || Role::AssociationAdmin === $user->role;
    }
}
