<?php
declare(strict_types=1);

namespace App\Tests\Unit\Domain\Model;

use App\Domain\Exception\UserException;
use App\Domain\Model\Association;
use App\Domain\Model\Role;
use App\Domain\Model\User;
use App\Domain\Service\SlugGenerator;
use App\Domain\ValueObject\Email;
use App\Domain\ValueObject\Slug;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

#[CoversClass(User::class)]
final class UserTest extends TestCase
{
    use ClockSensitiveTrait;

    public function testAMemberBelongsToItsAssociation(): void
    {
        $association = Association::register('Club', self::slugGenerator());

        $user = User::forAssociation($association, new Email('john@example.com'), ' John ', ' Doe ');

        self::assertSame($association, $user->association);
        self::assertSame((string) $association->id, (string) $user->association->id);
        self::assertSame('John', $user->firstName);
        self::assertSame('Doe', $user->lastName);
        self::assertSame(Role::User, $user->role);
        self::assertSame(['ROLE_USER'], $user->getRoles());
        self::assertFalse($user->isSuperAdmin());
        self::assertTrue($user->isMemberOf($association));
        self::assertFalse($user->isMemberOf($this->association()));
    }

    public function testAMemberCanBeAnAssociationAdmin(): void
    {
        $user = User::forAssociation($this->association(), new Email('john@example.com'), 'John', 'Doe', Role::AssociationAdmin);

        self::assertSame(['ROLE_ASSOCIATION_ADMIN'], $user->getRoles());
    }

    public function testAMemberCannotBeASuperAdmin(): void
    {
        $this->expectException(UserException::class);

        User::forAssociation($this->association(), new Email('john@example.com'), 'John', 'Doe', Role::SuperAdmin);
    }

    public function testASuperAdminHasNoAssociation(): void
    {
        $user = User::superAdmin(new Email('admin@example.com'), 'Ada', 'Admin');

        self::assertNull($user->association);
        self::assertNull($user->association);
        self::assertSame(['ROLE_SUPER_ADMIN'], $user->getRoles());
        self::assertTrue($user->isSuperAdmin());
        self::assertFalse($user->isMemberOf($this->association()));
    }

    public function testItIsIdentifiedByItsEmailForSecurity(): void
    {
        $user = User::superAdmin(new Email('Admin@Example.com'), 'Ada', 'Admin');

        self::assertSame('admin@example.com', $user->getUserIdentifier());
    }

    public function testAMemberAddedByAnAdminHasNoNameAndNoLoginYet(): void
    {
        $user = User::forAssociation($this->association(), new Email('john@example.com'), role: Role::AssociationAdmin);

        self::assertNull($user->firstName);
        self::assertNull($user->lastName);
        self::assertNull($user->lastLoginAt);
        self::assertSame(Role::AssociationAdmin, $user->role);
    }

    #[TestWith(['', ' '])]
    #[TestWith([null, null])]
    public function testABlankNameIsNull(?string $firstName, ?string $lastName): void
    {
        $user = User::forAssociation($this->association(), new Email('john@example.com'), $firstName, $lastName);

        self::assertNull($user->firstName);
        self::assertNull($user->lastName);
    }

    #[TestWith(['John', 'Doe', 'John Doe'])]
    #[TestWith(['John', null, 'John'])]
    #[TestWith([null, 'Doe', 'Doe'])]
    #[TestWith([null, null, 'john@example.com'])]
    public function testTheDisplayNameIsTheFullNameOrTheEmail(?string $firstName, ?string $lastName, string $expected): void
    {
        $user = User::forAssociation($this->association(), new Email('john@example.com'), $firstName, $lastName);

        self::assertSame($expected, $user->displayName());
    }

    public function testALoginCopiesTheNamesAndRecordsTheDate(): void
    {
        $clock = self::mockTime('2026-12-10 10:00:00');
        $user = User::forAssociation($this->association(), new Email('john@example.com'));
        $clock->sleep(3600);

        $user->recordLogin(' Jane ', ' Smith ', new \DateTimeImmutable('2026-12-18 09:30:00'));

        self::assertSame('Jane', $user->firstName);
        self::assertSame('Smith', $user->lastName);
        self::assertEquals(new \DateTimeImmutable('2026-12-18 09:30:00'), $user->lastLoginAt);
        self::assertEquals(new \DateTimeImmutable('2026-12-10 11:00:00'), $user->updatedAt);
    }

    #[TestWith([null, null])]
    #[TestWith(['', ' '])]
    public function testALoginWithoutNamesKeepsTheNames(?string $givenName, ?string $familyName): void
    {
        $clock = self::mockTime('2026-12-10 10:00:00');
        $user = $this->member();
        $clock->sleep(3600);

        $user->recordLogin($givenName, $familyName, new \DateTimeImmutable('2026-12-18 09:30:00'));

        self::assertSame('John', $user->firstName);
        self::assertSame('Doe', $user->lastName);
        self::assertEquals(new \DateTimeImmutable('2026-12-18 09:30:00'), $user->lastLoginAt);
        self::assertEquals(new \DateTimeImmutable('2026-12-10 10:00:00'), $user->updatedAt, 'A login alone is not a change of the user.');
    }

    public function testALoginCutsANameLongerThanTheColumn(): void
    {
        $user = $this->member();

        $user->recordLogin(str_repeat('é', 120), null, new \DateTimeImmutable());

        self::assertSame(str_repeat('é', User::NAME_MAX_LENGTH), $user->firstName);
    }

    public function testEachUserGetsADistinctIdentity(): void
    {
        $first = User::superAdmin(new Email('a@example.com'), 'Ada', 'Admin');
        $second = User::superAdmin(new Email('b@example.com'), 'Ada', 'Admin');

        self::assertNotEquals((string) $first->id, (string) $second->id);
    }

    public function testItIsTimestampedOnCreation(): void
    {
        self::mockTime('2026-12-10 10:00:00');

        $user = User::superAdmin(new Email('admin@example.com'), 'Ada', 'Admin');

        self::assertEquals(new \DateTimeImmutable('2026-12-10 10:00:00'), $user->createdAt);
        self::assertEquals(new \DateTimeImmutable('2026-12-10 10:00:00'), $user->updatedAt);
    }

    public function testItIsRenamed(): void
    {
        $clock = self::mockTime('2026-12-10 10:00:00');
        $user = $this->member();
        $clock->sleep(3600);

        $user->rename('Jane', 'Smith');

        self::assertSame('Jane', $user->firstName);
        self::assertSame('Smith', $user->lastName);
        self::assertEquals(new \DateTimeImmutable('2026-12-10 11:00:00'), $user->updatedAt);
    }

    public function testItChangesItsEmail(): void
    {
        $clock = self::mockTime('2026-12-10 10:00:00');
        $user = $this->member();
        $clock->sleep(3600);

        $user->changeEmail(new Email('jane@example.com'));

        self::assertSame('jane@example.com', $user->email->value);
        self::assertEquals(new \DateTimeImmutable('2026-12-10 11:00:00'), $user->updatedAt);
    }

    public function testAnAdminPromotesAndDemotesAMember(): void
    {
        $clock = self::mockTime('2026-12-10 10:00:00');
        $user = $this->member();
        $admin = $this->admin($user->association);
        $clock->sleep(3600);

        $user->changeRole(Role::AssociationAdmin, $admin, 1);

        self::assertSame(Role::AssociationAdmin, $user->role);
        self::assertEquals(new \DateTimeImmutable('2026-12-10 11:00:00'), $user->updatedAt);

        $user->changeRole(Role::User, $admin, 2);

        self::assertSame(Role::User, $user->role);
    }

    public function testAUserCannotChangeTheirOwnRole(): void
    {
        $admin = $this->admin();

        $this->expectExceptionObject(UserException::cannotChangeOwnRole());

        $admin->changeRole(Role::User, $admin, 2);
    }

    public function testTheLastAdminCannotBeDemoted(): void
    {
        $admin = $this->admin();
        $other = $this->member($admin->association);

        $this->expectExceptionObject(UserException::lastAdmin());

        $admin->changeRole(Role::User, $other, 1);
    }

    public function testAMemberCannotBecomeASuperAdmin(): void
    {
        $user = $this->member();

        $this->expectException(UserException::class);

        $user->changeRole(Role::SuperAdmin, $this->admin($user->association), 1);
    }

    public function testASuperAdminCannotChangeItsRole(): void
    {
        $user = User::superAdmin(new Email('admin@example.com'), 'Ada', 'Admin');

        $this->expectException(UserException::class);

        $user->changeRole(Role::AssociationAdmin, $this->admin(), 1);
    }

    public function testAnAdminCanRemoveAMemberOrAnotherAdmin(): void
    {
        $admin = $this->admin();

        $this->member($admin->association)->assertRemovableBy($admin, 1);
        $this->admin($admin->association)->assertRemovableBy($admin, 2);

        $this->addToAssertionCount(2);
    }

    public function testAUserCannotRemoveThemself(): void
    {
        $admin = $this->admin();

        $this->expectExceptionObject(UserException::cannotRemoveSelf());

        $admin->assertRemovableBy($admin, 2);
    }

    public function testTheLastAdminCannotBeRemoved(): void
    {
        $admin = $this->admin();

        $this->expectExceptionObject(UserException::lastAdmin());

        $admin->assertRemovableBy($this->member($admin->association), 1);
    }

    private function association(): Association
    {
        return Association::register('Club', self::slugGenerator());
    }

    private function member(?Association $association = null): User
    {
        return User::forAssociation($association ?? $this->association(), new Email('john@example.com'), 'John', 'Doe');
    }

    private function admin(?Association $association = null): User
    {
        return User::forAssociation($association ?? $this->association(), new Email('ada@example.com'), 'Ada', 'Admin', Role::AssociationAdmin);
    }

    private static function slugGenerator(string $slug = 'stub'): SlugGenerator
    {
        $slugGenerator = self::createStub(SlugGenerator::class);
        $slugGenerator->method('generate')->willReturn(new Slug($slug));

        return $slugGenerator;
    }
}
