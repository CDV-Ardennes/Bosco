<?php
declare(strict_types=1);

namespace App\Tests\Unit\Application\Member;

use App\Application\Member\ChangeMemberRole;
use App\Domain\Exception\UserException;
use App\Domain\Model\Role;
use App\Domain\Model\User;
use App\Domain\ValueObject\Email;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(ChangeMemberRole::class)]
final class ChangeMemberRoleTest extends MemberUseCaseTestCase
{
    public function testAnAdminPromotesAMember(): void
    {
        $repository = $this->repository();
        $repository->expects($this->once())->method('save')->with($this->member);

        new ChangeMemberRole($repository)($this->admin, $this->member, Role::AssociationAdmin);

        self::assertSame(Role::AssociationAdmin, $this->member->role);
    }

    public function testAnAdminCannotChangeTheirOwnRole(): void
    {
        $repository = $this->repository();
        $repository->expects($this->never())->method('save');

        $this->expectExceptionObject(UserException::cannotChangeOwnRole());

        new ChangeMemberRole($repository)($this->admin, $this->admin, Role::User);
    }

    public function testTheLastAdminCannotBeDemoted(): void
    {
        $repository = $this->repository();
        $repository->expects($this->never())->method('save');

        $this->expectExceptionObject(UserException::lastAdmin());

        new ChangeMemberRole($repository)($this->member, $this->admin, Role::User);
    }

    public function testASuperAdminPromotesAMemberThenDemotesTheFormerAdmin(): void
    {
        $superAdmin = User::superAdmin(new Email('ada@example.com'));
        $repository = $this->repository();
        $repository->expects($this->exactly(2))->method('save');
        $changeMemberRole = new ChangeMemberRole($repository);

        $changeMemberRole($superAdmin, $this->member, Role::AssociationAdmin);
        $changeMemberRole($superAdmin, $this->admin, Role::User);

        self::assertSame(Role::AssociationAdmin, $this->member->role);
        self::assertSame(Role::User, $this->admin->role);
    }

    public function testASuperAdminCannotDemoteTheLastAdmin(): void
    {
        $repository = $this->repository();
        $repository->expects($this->never())->method('save');

        $this->expectExceptionObject(UserException::lastAdmin());

        new ChangeMemberRole($repository)(User::superAdmin(new Email('ada@example.com')), $this->admin, Role::User);
    }

    public function testNobodyBecomesASuperAdmin(): void
    {
        $repository = $this->repository();
        $repository->expects($this->never())->method('save');

        $this->expectExceptionObject(UserException::superAdminCannotBelongToAssociation());

        new ChangeMemberRole($repository)(User::superAdmin(new Email('ada@example.com')), $this->member, Role::SuperAdmin);
    }

    public function testTheRoleOfASuperAdminDoesNotChange(): void
    {
        $other = User::superAdmin(new Email('grace@example.com'));

        $repository = $this->repository();
        $repository->expects($this->never())->method('save');

        $this->expectExceptionObject(UserException::notAnAssociationMember($other->id));

        new ChangeMemberRole($repository)(User::superAdmin(new Email('ada@example.com')), $other, Role::User);
    }
}
