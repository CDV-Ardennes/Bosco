<?php
declare(strict_types=1);

namespace App\Tests\Integration\Infrastructure\Repository;

use App\Domain\Exception\UserException;
use App\Domain\Model\Association;
use App\Domain\Model\Role;
use App\Domain\Model\User;
use App\Domain\Repository\AssociationRepository;
use App\Domain\Repository\UserRepository;
use App\Domain\Service\SlugGenerator;
use App\Domain\ValueObject\Email;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\UserId;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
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
        self::assertSame('hash', $loaded->getPassword());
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
        $admin = User::superAdmin(new Email('admin@example.com'), 'Ada', 'Admin', 'hash');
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
        $this->member($this->association('Club de tennis'), 'other@example.com');
        $this->repository->save(User::superAdmin(new Email('admin@example.com'), 'Ada', 'Admin', 'hash'));

        $users = $this->repository->listByAssociation($association->id);

        self::assertSame(
            ['bob@example.com', 'alice@example.com', 'zoe@example.com'],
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
        $admin = User::superAdmin(new Email('admin@example.com'), 'Ada', 'Admin', 'hash');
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

    public function testDeletingAnAssociationDeletesItsMembers(): void
    {
        $association = $this->association('Club de voile');
        $this->member($association, 'john@example.com');
        $this->repository->save(User::superAdmin(new Email('admin@example.com'), 'Ada', 'Admin', 'hash'));
        $connection = $this->em->getConnection();

        $connection->executeStatement('DELETE FROM association WHERE id = ?', [(string) $association->id]);

        self::assertSame(['admin@example.com'], $connection->fetchFirstColumn('SELECT email FROM app_user'));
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
        string $firstName = 'John',
        string $lastName = 'Doe',
        Role $role = Role::User,
    ): User {
        $user = User::forAssociation($association, new Email($email), $firstName, $lastName, 'hash', $role);
        $this->repository->save($user);

        return $user;
    }
}
