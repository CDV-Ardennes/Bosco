<?php
declare(strict_types=1);

namespace App\Tests\Unit\Application\Member;

use App\Application\Member\ChangeMemberRole;
use App\Domain\Exception\UserException;
use App\Domain\Model\Role;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(ChangeMemberRole::class)]
final class ChangeMemberRoleTest extends MemberUseCaseTestCase
{
    public function testAnAdminPromotesAMember(): void
    {
        $repository = $this->repository();
        $repository->expects($this->once())->method('save')->with($this->member);

        new ChangeMemberRole($repository)($this->association->id, $this->admin->id, $this->member->id, Role::AssociationAdmin);

        self::assertSame(Role::AssociationAdmin, $this->member->role);
    }

    public function testAnAdminCannotChangeTheirOwnRole(): void
    {
        $repository = $this->repository();
        $repository->expects($this->never())->method('save');

        $this->expectExceptionObject(UserException::cannotChangeOwnRole());

        new ChangeMemberRole($repository)($this->association->id, $this->admin->id, $this->admin->id, Role::User);
    }

    public function testTheLastAdminCannotBeDemoted(): void
    {
        $repository = $this->repository();
        $repository->expects($this->never())->method('save');

        $this->expectExceptionObject(UserException::lastAdmin());

        new ChangeMemberRole($repository)($this->association->id, $this->member->id, $this->admin->id, Role::User);
    }
}
