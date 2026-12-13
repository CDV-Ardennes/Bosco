<?php
declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Security;

use App\Domain\Model\User;
use App\Domain\Repository\UserRepository;
use App\Domain\ValueObject\Email;
use App\Infrastructure\Security\UserProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\InMemoryUser;

#[CoversClass(UserProvider::class)]
final class UserProviderTest extends TestCase
{
    private UserProvider $provider;
    private User $admin;

    protected function setUp(): void
    {
        $this->admin = User::superAdmin(new Email('admin@example.com'), 'Ada', 'Admin', 'hash');
        $userRepository = self::createStub(UserRepository::class);
        $userRepository->method('findByEmail')->willReturnCallback(
            fn (Email $email): ?User => 'admin@example.com' === $email->value ? $this->admin : null,
        );
        $this->provider = new UserProvider($userRepository);
    }

    #[TestWith(['admin@example.com'])]
    #[TestWith(['Admin@Example.COM'])]
    public function testItLoadsAUserByEmailIgnoringTheCase(string $identifier): void
    {
        self::assertSame($this->admin, $this->provider->loadUserByIdentifier($identifier));
    }

    #[TestWith(['nobody@example.com'])]
    #[TestWith(['not-an-email'])]
    public function testItThrowsWhenNoUserMatches(string $identifier): void
    {
        try {
            $this->provider->loadUserByIdentifier($identifier);
            self::fail('UserNotFoundException was not thrown');
        } catch (UserNotFoundException $e) {
            self::assertSame($identifier, $e->getUserIdentifier());
        }
    }

    public function testItRefreshesAUser(): void
    {
        self::assertSame($this->admin, $this->provider->refreshUser($this->admin));
    }

    public function testItSupportsOnlyTheDomainUser(): void
    {
        self::assertTrue($this->provider->supportsClass(User::class));
        self::assertFalse($this->provider->supportsClass(InMemoryUser::class));

        $this->expectException(UnsupportedUserException::class);

        $this->provider->refreshUser(new InMemoryUser('admin@example.com', 'hash'));
    }

    public function testItUpgradesAPassword(): void
    {
        $userRepository = $this->createMock(UserRepository::class);
        $userRepository->expects($this->once())->method('save')->with($this->admin);

        new UserProvider($userRepository)->upgradePassword($this->admin, 'new-hash');

        self::assertSame('new-hash', $this->admin->getPassword());
    }
}
