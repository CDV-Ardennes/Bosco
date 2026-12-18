<?php
declare(strict_types=1);

namespace App\Tests\Unit\Application\Member;

use App\Domain\Model\Association;
use App\Domain\Model\Role;
use App\Domain\Model\User;
use App\Domain\Repository\UserRepository;
use App\Domain\Service\SlugGenerator;
use App\Domain\ValueObject\Email;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\UserId;
use App\Domain\ValueObject\Slug;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

abstract class MemberUseCaseTestCase extends TestCase
{
    protected Association $association;
    protected User $admin;
    protected User $member;

    protected function setUp(): void
    {
        $slugGenerator = self::createStub(SlugGenerator::class);
        $slugGenerator->method('generate')->willReturn(new Slug('club-de-voile'));
        $this->association = Association::register('Club de voile', $slugGenerator);
        $this->admin = User::forAssociation($this->association, new Email('lea@example.com'), 'Léa', 'Martin', Role::AssociationAdmin);
        $this->member = User::forAssociation($this->association, new Email('jane@example.com'), 'Jane', 'Doe');
    }

    /**
     * A repository that knows the admin and the member, and lists the admins among them.
     */
    protected function repository(): UserRepository&MockObject
    {
        $users = [(string) $this->admin->id => $this->admin, (string) $this->member->id => $this->member];
        $repository = $this->createMock(UserRepository::class);
        $repository->method('get')->willReturnCallback(static fn (AssociationId $associationId, UserId $id): User => $users[(string) $id]);
        $repository->method('listAdminsByAssociation')->willReturnCallback(
            static fn (): array => array_values(array_filter($users, static fn (User $user): bool => Role::AssociationAdmin === $user->role)),
        );

        return $repository;
    }
}
