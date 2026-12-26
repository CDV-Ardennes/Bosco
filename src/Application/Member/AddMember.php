<?php
declare(strict_types=1);

namespace App\Application\Member;

use App\Domain\Exception\AssociationException;
use App\Domain\Model\Association;
use App\Domain\Model\Role;
use App\Domain\Model\User;
use App\Domain\Repository\UserRepository;
use App\Domain\ValueObject\Email;

/**
 * Adds a member to an association, then sends them the welcome email. The member has no name until their first login
 * with Coupée (ADR 0034). The form checks that the email is free (ADR 0009).
 */
final readonly class AddMember
{
    public function __construct(
        private UserRepository $userRepository,
        private SendWelcomeEmail $sendWelcomeEmail,
    ) {
    }

    /**
     * @throws AssociationException when the association is deactivated: the member could not log in (ADR 0035)
     */
    public function __invoke(Association $association, Email $email, Role $role): User
    {
        if (!$association->isActive()) {
            throw AssociationException::deactivated($association->id);
        }

        $member = User::forAssociation($association, $email, role: $role);
        $this->userRepository->save($member);
        ($this->sendWelcomeEmail)($member);

        return $member;
    }
}
