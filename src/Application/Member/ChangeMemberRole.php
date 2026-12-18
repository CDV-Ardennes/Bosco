<?php
declare(strict_types=1);

namespace App\Application\Member;

use App\Domain\Exception\UserException;
use App\Domain\Model\Role;
use App\Domain\Repository\UserRepository;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\UserId;

final readonly class ChangeMemberRole
{
    public function __construct(private UserRepository $userRepository)
    {
    }

    /**
     * @throws UserException when the actor changes their own role, or demotes the last admin
     */
    public function __invoke(AssociationId $associationId, UserId $actorId, UserId $memberId, Role $role): void
    {
        $actor = $this->userRepository->get($associationId, $actorId);
        $member = $this->userRepository->get($associationId, $memberId);
        $member->changeRole($role, $actor, \count($this->userRepository->listAdminsByAssociation($associationId)));
        $this->userRepository->save($member);
    }
}
