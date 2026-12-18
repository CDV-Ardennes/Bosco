<?php
declare(strict_types=1);

namespace App\Tests\Unit\Application\Member;

use App\Application\Member\RemoveMember;
use App\Domain\Exception\UserException;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(RemoveMember::class)]
final class RemoveMemberTest extends MemberUseCaseTestCase
{
    public function testAnAdminRemovesAMember(): void
    {
        $repository = $this->repository();
        $repository->expects($this->once())->method('remove')->with($this->member);

        new RemoveMember($repository)($this->association->id, $this->admin->id, $this->member->id);
    }

    public function testAnAdminCannotRemoveThemself(): void
    {
        $repository = $this->repository();
        $repository->expects($this->never())->method('remove');

        $this->expectExceptionObject(UserException::cannotRemoveSelf());

        new RemoveMember($repository)($this->association->id, $this->admin->id, $this->admin->id);
    }

    public function testTheLastAdminCannotBeRemoved(): void
    {
        $repository = $this->repository();
        $repository->expects($this->never())->method('remove');

        $this->expectExceptionObject(UserException::lastAdmin());

        new RemoveMember($repository)($this->association->id, $this->member->id, $this->admin->id);
    }
}
