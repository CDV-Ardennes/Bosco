<?php
declare(strict_types=1);

namespace App\Application\Member;

use App\Domain\Exception\UserException;
use App\Domain\Model\Role;
use App\Domain\Model\User;
use App\Domain\Repository\UserRepository;

/**
 * Changes the role of a member of an association. The actor is an admin of the association or a super admin: the
 * controllers check it (ADR 0011, ADR 0035).
 */
final readonly class ChangeMemberRole
{
    public function __construct(private UserRepository $userRepository)
    {
    }

    /**
     * @throws UserException when the actor changes their own role, or demotes the last admin, or when the user is a
     *                       super admin
     */
    public function __invoke(User $actor, User $member, Role $role): void
    {
        $associationId = $member->association->id ?? throw UserException::notAnAssociationMember($member->id);
        $member->changeRole($role, $actor, \count($this->userRepository->listAdminsByAssociation($associationId)));
        $this->userRepository->save($member);
    }
}
