<?php
declare(strict_types=1);

namespace App\Tests\Integration\Infrastructure\Repository;

use App\Domain\Exception\UserException;
use App\Domain\Model\Association;
use App\Domain\Model\Role;
use App\Domain\Model\User;
use App\Domain\Repository\AssociationRepository;
use App\Domain\Repository\UserRepository;
use App\Domain\Repository\UserSearch;
use App\Domain\Service\SlugGenerator;
use App\Domain\ValueObject\Email;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\UserId;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class DoctrineUserRepositoryTest extends KernelTestCase
{
    use ClockSensitiveTrait;

    private UserRepository $repository;
    private AssociationRepository $associationRepository;
    private SlugGenerator $slugGenerator;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->repository = self::getContainer()->get(UserRepository::class);
        $this->associationRepository = self::getContainer()->get(AssociationRepository::class);
        $this->slugGenerator = self::getContainer()->get(SlugGenerator::class);
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testItRoundTripsAMemberOfAnAssociation(): void
    {
        // The columns store whole seconds.
        self::mockTime('2026-12-10 10:00:00');
        $association = $this->association('Club de voile');
        $user = $this->member($association, 'john@example.com', role: Role::AssociationAdmin);
        $this->em->clear();

        $loaded = $this->repository->get(new AssociationId((string) $association->id), new UserId((string) $user->id));

        self::assertNotSame($user, $loaded);
        self::assertEquals($user->id, $loaded->id);
        self::assertSame('john@example.com', $loaded->email->value);
        self::assertSame('John', $loaded->firstName);
        self::assertSame('Doe', $loaded->lastName);
        self::assertNull($loaded->lastLoginAt);
        self::assertSame(Role::AssociationAdmin, $loaded->role);
        self::assertSame((string) $association->id, (string) $loaded->association?->id);
        self::assertTrue($this->em->getUnitOfWork()->isUninitializedObject($loaded->association), 'Reading the association id loaded the association.');
        self::assertSame('Club de voile', $loaded->association?->name);
        self::assertEquals($user->createdAt, $loaded->createdAt);
        self::assertEquals($user->updatedAt, $loaded->updatedAt);
    }

    public function testAUserOfAnotherAssociationIsNotFound(): void
    {
        $user = $this->member($this->association('Club de voile'), 'john@example.com');
        $other = $this->association('Club de tennis');

        $this->expectException(UserException::class);

        $this->repository->get($other->id, $user->id);
    }

    public function testASuperAdminIsNotFoundInAnAssociation(): void
    {
        $association = $this->association('Club de voile');
        $admin = User::superAdmin(new Email('admin@example.com'), 'Ada', 'Admin');
        $this->repository->save($admin);

        $this->expectException(UserException::class);

        $this->repository->get($association->id, $admin->id);
    }

    public function testItListsTheMembersOfOneAssociationOnly(): void
    {
        $association = $this->association('Club de voile');
        $this->member($association, 'zoe@example.com', 'Zoé', 'Martin');
        $this->member($association, 'alice@example.com', 'Alice', 'Martin');
        $this->member($association, 'bob@example.com', 'Bob', 'Durand');
        $this->member($association, 'new-b@example.com', null, null);
        $this->member($association, 'new-a@example.com', null, null);
        $this->member($this->association('Club de tennis'), 'other@example.com');
        $this->repository->save(User::superAdmin(new Email('admin@example.com'), 'Ada', 'Admin'));

        $users = $this->repository->listByAssociation($association->id);

        self::assertSame(
            ['bob@example.com', 'alice@example.com', 'zoe@example.com', 'new-a@example.com', 'new-b@example.com'],
            array_map(static fn (User $user): string => $user->email->value, $users),
        );
    }

    public function testItListsTheAdminsOfOneAssociationOnly(): void
    {
        $association = $this->association('Club de voile');
        $this->member($association, 'zoe@example.com', 'Zoé', 'Martin', Role::AssociationAdmin);
        $this->member($association, 'bob@example.com', 'Bob', 'Durand', Role::AssociationAdmin);
        $this->member($association, 'alice@example.com', 'Alice', 'Martin');
        $this->member($this->association('Club de tennis'), 'other@example.com', role: Role::AssociationAdmin);

        $admins = $this->repository->listAdminsByAssociation($association->id);

        self::assertSame(
            ['bob@example.com', 'zoe@example.com'],
            array_map(static fn (User $user): string => $user->email->value, $admins),
        );
    }

    public function testItFindsAUserByEmailAcrossAssociations(): void
    {
        $admin = User::superAdmin(new Email('admin@example.com'), 'Ada', 'Admin');
        $this->repository->save($admin);
        $member = $this->member($this->association('Club de voile'), 'john@example.com');

        self::assertSame($admin, $this->repository->findByEmail(new Email('admin@example.com')));
        self::assertSame($member, $this->repository->findByEmail(new Email('John@Example.com')));
        self::assertNull($this->repository->findByEmail(new Email('nobody@example.com')));
    }

    public function testTheEmailIsUniqueAcrossAssociations(): void
    {
        $this->member($this->association('Club de voile'), 'john@example.com');

        $this->expectException(UniqueConstraintViolationException::class);

        $this->member($this->association('Club de tennis'), 'john@example.com');
    }

    public function testItRoundTripsTheNamesAndTheLastLoginOfCoupee(): void
    {
        $user = $this->member($this->association('Club de voile'), 'john@example.com', null, null);
        $user->recordLogin('Jean', 'Dupont', new \DateTimeImmutable('2026-12-18 09:30:00'));
        $this->repository->save($user);
        $this->em->clear();

        $loaded = $this->repository->findByEmail(new Email('john@example.com'));

        self::assertNotNull($loaded);
        self::assertSame('Jean', $loaded->firstName);
        self::assertSame('Dupont', $loaded->lastName);
        self::assertEquals(new \DateTimeImmutable('2026-12-18 09:30:00'), $loaded->lastLoginAt);
    }

    public function testRemovingAMemberKeepsTheirAuditLogEntriesWithoutThem(): void
    {
        $association = $this->association('Club de voile');
        $user = $this->member($association, 'john@example.com');
        $connection = $this->em->getConnection();
        $connection->executeStatement(
            "INSERT INTO audit_log (id, association_id, actor_id, action, target_type, target_id, changes, occurred_at) VALUES (gen_random_uuid(), ?, ?, 'category.created', 'category', gen_random_uuid(), '{}', NOW())",
            [(string) $association->id, (string) $user->id],
        );

        $this->repository->remove($user);

        self::assertNull($this->repository->findByEmail(new Email('john@example.com')));
        self::assertSame([null], $connection->fetchFirstColumn('SELECT actor_id FROM audit_log WHERE action = ?', ['category.created']));
    }

    public function testDeletingAnAssociationDeletesItsMembers(): void
    {
        $association = $this->association('Club de voile');
        $this->member($association, 'john@example.com');
        $this->repository->save(User::superAdmin(new Email('admin@example.com'), 'Ada', 'Admin'));
        $connection = $this->em->getConnection();

        $connection->executeStatement('DELETE FROM association WHERE id = ?', [(string) $association->id]);

        self::assertSame(['admin@example.com'], $connection->fetchFirstColumn('SELECT email FROM app_user'));
    }

    public function testItFindsAnyUserOfThePlatformById(): void
    {
        $member = $this->member($this->association('Club de voile'), 'john@example.com');
        $admin = User::superAdmin(new Email('admin@example.com'));
        $this->repository->save($admin);

        self::assertSame($member, $this->repository->getById($member->id));
        self::assertSame($admin, $this->repository->getById($admin->id));

        $this->expectException(UserException::class);

        $this->repository->getById(UserId::create());
    }

    /**
     * @param list<string> $expected
     */
    #[TestWith(['', ['bob@example.com', 'zoe@tennis.fr', 'ada@example.com', 'new_user@example.com']])]
    #[TestWith([' DURAND ', ['bob@example.com', 'zoe@tennis.fr']])]
    #[TestWith(['zoé', ['zoe@tennis.fr']])]
    #[TestWith(['bob durand', ['bob@example.com']])]
    #[TestWith(['Durand Bob', ['bob@example.com']])]
    #[TestWith(['tennis.fr', ['zoe@tennis.fr']])]
    #[TestWith(['new_', ['new_user@example.com']])]
    #[TestWith(['%', []])]
    #[TestWith(['nobody', []])]
    public function testItSearchesEveryUserByNameAndEmail(string $query, array $expected): void
    {
        $this->users();

        self::assertSame($expected, self::emails($this->repository->search(new UserSearch($query), 1, 10)));
    }

    public function testItFiltersTheUsersByAssociation(): void
    {
        $tennis = $this->users();

        self::assertSame(['zoe@tennis.fr'], self::emails($this->repository->search(new UserSearch(associationId: $tennis->id), 1, 10)));
        self::assertSame([], self::emails($this->repository->search(new UserSearch('bob', $tennis->id), 1, 10)));
    }

    public function testItPaginatesTheUsers(): void
    {
        $this->users();

        $pager = $this->repository->search(new UserSearch(), 2, 3);

        self::assertCount(4, $pager);
        self::assertSame(['new_user@example.com'], self::emails($pager));
    }

    public function testItCountsTheUsersOfEachAssociation(): void
    {
        $tennis = $this->users();
        $empty = $this->association('Aviron');

        $counts = $this->repository->countByAssociation();

        self::assertCount(2, $counts);
        self::assertSame(1, $counts[(string) $tennis->id]);
        self::assertArrayNotHasKey((string) $empty->id, $counts);
    }

    /**
     * Two members of a sailing club, one of a tennis club and a super admin.
     *
     * @return Association the tennis club
     */
    private function users(): Association
    {
        $sailing = $this->association('Club de voile');
        $tennis = $this->association('Club de tennis');
        $this->member($sailing, 'new_user@example.com', null, null);
        $this->member($tennis, 'zoe@tennis.fr', 'Zoé', 'Durand');
        $this->member($sailing, 'bob@example.com', 'Bob', 'Durand');
        $this->repository->save(User::superAdmin(new Email('ada@example.com'), 'Ada', 'Lovelace'));

        return $tennis;
    }

    /**
     * @param iterable<User> $users
     *
     * @return list<string>
     */
    private static function emails(iterable $users): array
    {
        $emails = [];
        foreach ($users as $user) {
            $emails[] = $user->email->value;
        }

        return $emails;
    }

    private function association(string $name): Association
    {
        $association = Association::register($name, $this->slugGenerator);
        $this->associationRepository->save($association);

        return $association;
    }

    private function member(
        Association $association,
        string $email,
        ?string $firstName = 'John',
        ?string $lastName = 'Doe',
        Role $role = Role::User,
    ): User {
        $user = User::forAssociation($association, new Email($email), $firstName, $lastName, $role);
        $this->repository->save($user);

        return $user;
    }
}
