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
 * Grants the management of the usage guides of an association (attach, replace, remove) to its admins, except in the
 * demo, so that visitors put no files in the storage (ADR 0033, ADR 0037). Everyone can read a guide.
 *
 * @extends Voter<self::MANAGE, Association>
 */
final class UsageGuideVoter extends Voter
{
    public const string MANAGE = 'USAGE_GUIDE_MANAGE';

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
