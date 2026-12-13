<?php
declare(strict_types=1);

namespace App\Tests\Unit\Domain\Model;

use App\Domain\Event\DomainEvent;
use App\Domain\Event\RecordsEvents;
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

        $user = User::forAssociation($association, new Email('john@example.com'), ' John ', ' Doe ', 'hash');

        self::assertSame($association, $user->association);
        self::assertSame((string) $association->id, (string) $user->association->id);
        self::assertSame('John', $user->firstName);
        self::assertSame('Doe', $user->lastName);
        self::assertSame(Role::User, $user->role);
        self::assertSame(['ROLE_USER'], $user->getRoles());
        self::assertFalse($user->isSuperAdmin());
    }

    public function testAMemberCanBeAnAssociationAdmin(): void
    {
        $user = User::forAssociation($this->association(), new Email('john@example.com'), 'John', 'Doe', 'hash', Role::AssociationAdmin);

        self::assertSame(['ROLE_ASSOCIATION_ADMIN'], $user->getRoles());
    }

    public function testAMemberCannotBeASuperAdmin(): void
    {
        $this->expectException(UserException::class);

        User::forAssociation($this->association(), new Email('john@example.com'), 'John', 'Doe', 'hash', Role::SuperAdmin);
    }

    public function testASuperAdminHasNoAssociation(): void
    {
        $user = User::superAdmin(new Email('admin@example.com'), 'Ada', 'Admin', 'hash');

        self::assertNull($user->association);
        self::assertNull($user->association);
        self::assertSame(['ROLE_SUPER_ADMIN'], $user->getRoles());
        self::assertTrue($user->isSuperAdmin());
    }

    public function testItIsIdentifiedByItsEmailForSecurity(): void
    {
        $user = User::superAdmin(new Email('Admin@Example.com'), 'Ada', 'Admin', 'hash');

        self::assertSame('admin@example.com', $user->getUserIdentifier());
        self::assertSame('hash', $user->getPassword());
    }

    #[TestWith(['', 'Doe'])]
    #[TestWith(['John', ' '])]
    public function testItRejectsAnEmptyName(string $firstName, string $lastName): void
    {
        $this->expectException(UserException::class);

        User::forAssociation($this->association(), new Email('john@example.com'), $firstName, $lastName, 'hash');
    }

    public function testEachUserGetsADistinctIdentity(): void
    {
        $first = User::superAdmin(new Email('a@example.com'), 'Ada', 'Admin', 'hash');
        $second = User::superAdmin(new Email('b@example.com'), 'Ada', 'Admin', 'hash');

        self::assertNotEquals((string) $first->id, (string) $second->id);
    }

    public function testItIsTimestampedOnCreation(): void
    {
        self::mockTime('2026-12-10 10:00:00');

        $user = User::superAdmin(new Email('admin@example.com'), 'Ada', 'Admin', 'hash');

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

    public function testItChangesItsPassword(): void
    {
        $clock = self::mockTime('2026-12-10 10:00:00');
        $user = $this->member();
        $clock->sleep(3600);

        $user->changePassword('new-hash');

        self::assertSame('new-hash', $user->getPassword());
        self::assertEquals(new \DateTimeImmutable('2026-12-10 11:00:00'), $user->updatedAt);
    }

    public function testAMemberIsGrantedAndRevokedTheAssociationAdminRole(): void
    {
        $clock = self::mockTime('2026-12-10 10:00:00');
        $user = $this->member();
        $clock->sleep(3600);

        $user->grantAssociationAdmin();

        self::assertSame(Role::AssociationAdmin, $user->role);
        self::assertEquals(new \DateTimeImmutable('2026-12-10 11:00:00'), $user->updatedAt);

        $user->revokeAssociationAdmin();

        self::assertSame(Role::User, $user->role);
    }

    public function testASuperAdminCannotBeGrantedTheAssociationAdminRole(): void
    {
        $user = User::superAdmin(new Email('admin@example.com'), 'Ada', 'Admin', 'hash');

        $this->expectException(UserException::class);

        $user->grantAssociationAdmin();
    }

    public function testASuperAdminCannotLoseItsRole(): void
    {
        $user = User::superAdmin(new Email('admin@example.com'), 'Ada', 'Admin', 'hash');

        $this->expectException(UserException::class);

        $user->revokeAssociationAdmin();
    }

    private function association(): Association
    {
        return Association::register('Club', self::slugGenerator());
    }

    private function member(): User
    {
        return User::forAssociation($this->association(), new Email('john@example.com'), 'John', 'Doe', 'hash');
    }

    private static function slugGenerator(string $slug = 'stub'): SlugGenerator
    {
        $slugGenerator = self::createStub(SlugGenerator::class);
        $slugGenerator->method('generate')->willReturn(new Slug($slug));

        return $slugGenerator;
    }

    public function testItRecordsTheCreationOfAMember(): void
    {
        $association = $this->association();
        $user = User::forAssociation($association, new Email('john@example.com'), 'John', 'Doe', 'hash', Role::AssociationAdmin);

        $events = $user->releaseEvents();

        self::assertCount(1, $events);
        self::assertSame($association, $events[0]->association());
        self::assertSame('user', $events[0]->targetType());
        self::assertSame(
            ['user.created', (string) $user->id, ['email' => 'john@example.com', 'first_name' => 'John', 'last_name' => 'Doe', 'role' => 'ROLE_ASSOCIATION_ADMIN']],
            [$events[0]->action(), $events[0]->targetId(), $events[0]->changes()],
        );
    }

    public function testTheCreationOfASuperAdminIsAPlatformEvent(): void
    {
        $user = User::superAdmin(new Email('admin@example.com'), 'Ada', 'Admin', 'hash');

        self::assertNull($user->releaseEvents()[0]->association());
    }

    public function testItRecordsEachChangeWithoutThePasswordHash(): void
    {
        $user = $this->member();
        $user->releaseEvents();

        $user->rename('Jane', 'Doe');
        $user->changeEmail(new Email('jane@example.com'));
        $user->changePassword('new-hash');
        $user->grantAssociationAdmin();
        $user->revokeAssociationAdmin();

        $id = (string) $user->id;
        self::assertSame(
            [
                ['user.renamed', $id, ['first_name' => 'Jane', 'last_name' => 'Doe']],
                ['user.email_changed', $id, ['email' => 'jane@example.com']],
                ['user.password_changed', $id, []],
                ['user.association_admin_granted', $id, []],
                ['user.association_admin_revoked', $id, []],
            ],
            self::released($user),
        );
    }

    public function testItRecordsNothingWhenAValueDoesNotChange(): void
    {
        $user = $this->member();
        $user->releaseEvents();

        $user->rename(' John ', 'Doe');
        $user->changeEmail(new Email('JOHN@example.com'));
        $user->revokeAssociationAdmin();

        self::assertSame([], $user->releaseEvents());
    }

    /**
     * @return list<array{string, string, array<string, mixed>}> action, target id and changes of each released event
     */
    private static function released(RecordsEvents $aggregate): array
    {
        return array_map(
            static fn (DomainEvent $event): array => [$event->action(), $event->targetId(), $event->changes()],
            $aggregate->releaseEvents(),
        );
    }
}
