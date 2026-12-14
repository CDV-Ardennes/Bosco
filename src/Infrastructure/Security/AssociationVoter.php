<?php
declare(strict_types=1);

namespace App\Infrastructure\Security;

use App\Domain\Model\Association;
use App\Domain\Model\Role;
use App\Domain\Model\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Grants access to the pages of an association to its members only (ADR 0011), and to the admin pages of an
 * association to its admins only (ADR 0020).
 * A super admin has no association, so this voter denies access to them.
 *
 * @extends Voter<self::MEMBER|self::ADMIN, Association>
 */
final class AssociationVoter extends Voter
{
    public const string MEMBER = 'ASSOCIATION_MEMBER';
    public const string ADMIN = 'ASSOCIATION_ADMIN';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return \in_array($attribute, [self::MEMBER, self::ADMIN], true) && $subject instanceof Association;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        $member = $user instanceof User
            && null !== $user->association
            && (string) $user->association->id === (string) $subject->id;

        return self::ADMIN === $attribute ? $member && Role::AssociationAdmin === $user->role : $member;
    }
}
