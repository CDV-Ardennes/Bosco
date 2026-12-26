<?php
declare(strict_types=1);

namespace App\Application\Member;

use App\Domain\Exception\UserException;
use App\Domain\Model\User;
use App\Domain\Repository\UserRepository;

/**
 * Deletes a member of an association, or a super admin. The database deletes their access tokens and conversations,
 * and keeps the audit log entries, maintenances and inventories without them. The controllers check that the actor
 * can manage this user (ADR 0011, ADR 0035).
 */
final readonly class RemoveMember
{
    public function __construct(private UserRepository $userRepository)
    {
    }

    /**
     * @throws UserException when the actor removes themself, or the last admin of the association
     */
    public function __invoke(User $actor, User $member): void
    {
        $adminCount = null === $member->association ? 0 : \count($this->userRepository->listAdminsByAssociation($member->association->id));
        $member->assertRemovableBy($actor, $adminCount);
        $this->userRepository->remove($member);
    }
}
