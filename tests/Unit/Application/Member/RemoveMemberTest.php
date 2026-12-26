<?php
declare(strict_types=1);

namespace App\Tests\Unit\Application\Member;

use App\Application\Member\RemoveMember;
use App\Domain\Exception\UserException;
use App\Domain\Model\User;
use App\Domain\ValueObject\Email;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(RemoveMember::class)]
final class RemoveMemberTest extends MemberUseCaseTestCase
{
    public function testAnAdminRemovesAMember(): void
    {
        $repository = $this->repository();
        $repository->expects($this->once())->method('remove')->with($this->member);

        new RemoveMember($repository)($this->admin, $this->member);
    }

    public function testAnAdminCannotRemoveThemself(): void
    {
        $repository = $this->repository();
        $repository->expects($this->never())->method('remove');

        $this->expectExceptionObject(UserException::cannotRemoveSelf());

        new RemoveMember($repository)($this->admin, $this->admin);
    }

    public function testTheLastAdminCannotBeRemoved(): void
    {
        $repository = $this->repository();
        $repository->expects($this->never())->method('remove');

        $this->expectExceptionObject(UserException::lastAdmin());

        new RemoveMember($repository)($this->member, $this->admin);
    }

    public function testASuperAdminRemovesAMemberButNotTheLastAdmin(): void
    {
        $superAdmin = User::superAdmin(new Email('ada@example.com'));
        $repository = $this->repository();
        $repository->expects($this->once())->method('remove')->with($this->member);
        $removeMember = new RemoveMember($repository);
        $removeMember($superAdmin, $this->member);

        $this->expectExceptionObject(UserException::lastAdmin());

        $removeMember($superAdmin, $this->admin);
    }

    public function testASuperAdminRemovesAnotherSuperAdminButNotThemself(): void
    {
        $superAdmin = User::superAdmin(new Email('ada@example.com'));
        $other = User::superAdmin(new Email('grace@example.com'));
        $repository = $this->repository();
        $repository->expects($this->once())->method('remove')->with($other);
        $removeMember = new RemoveMember($repository);
        $removeMember($superAdmin, $other);

        $this->expectExceptionObject(UserException::cannotRemoveSelf());

        $removeMember($superAdmin, $superAdmin);
    }
}
