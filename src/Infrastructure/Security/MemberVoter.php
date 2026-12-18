<?php
declare(strict_types=1);

namespace App\Infrastructure\Security;

use App\Domain\Model\Association;
use App\Domain\Model\Role;
use App\Domain\Model\User;
use App\Infrastructure\Demo\DemoAssociation;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Grants the management of the members of an association (add, change the role, remove) to its admins, except in the
 * demo (ADR 0011, ADR 0033). The demo admin still sees the list, through AssociationVoter::ADMIN.
 *
 * @extends Voter<self::MANAGE, Association>
 */
final class MemberVoter extends Voter
{
    public const string MANAGE = 'MEMBER_MANAGE';

    public function __construct(private readonly DemoAssociation $demoAssociation)
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::MANAGE === $attribute && $subject instanceof Association;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();

        return $user instanceof User
            && $user->isMemberOf($subject)
            && Role::AssociationAdmin === $user->role
            && !$this->demoAssociation->isDemo($subject);
    }
}
