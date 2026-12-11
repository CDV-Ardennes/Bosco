<?php
declare(strict_types=1);

namespace App\Infrastructure\Security;

use App\Domain\Model\Association;
use App\Domain\Model\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Grants access to the pages of an association to its members only (ADR 0011).
 * A super admin has no association, so this voter denies access to them.
 *
 * @extends Voter<self::MEMBER, Association>
 */
final class AssociationVoter extends Voter
{
    public const string MEMBER = 'ASSOCIATION_MEMBER';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::MEMBER === $attribute && $subject instanceof Association;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();

        return $user instanceof User
            && null !== $user->associationId
            && (string) $user->associationId === (string) $subject->id;
    }
}
