<?php
declare(strict_types=1);

namespace App\Application\Member;

use App\Domain\Exception\UserException;
use App\Domain\Repository\UserRepository;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\UserId;

/**
 * Deletes a member. The database deletes their access tokens and conversations, and keeps the audit log entries,
 * maintenances and inventories without them.
 */
final readonly class RemoveMember
{
    public function __construct(private UserRepository $userRepository)
    {
    }

    /**
     * @throws UserException when the actor removes themself, or the last admin
     */
    public function __invoke(AssociationId $associationId, UserId $actorId, UserId $memberId): void
    {
        $actor = $this->userRepository->get($associationId, $actorId);
        $member = $this->userRepository->get($associationId, $memberId);
        $member->assertRemovableBy($actor, \count($this->userRepository->listAdminsByAssociation($associationId)));
        $this->userRepository->remove($member);
    }
}
