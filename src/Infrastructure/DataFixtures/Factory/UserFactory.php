<?php
declare(strict_types=1);

namespace App\Infrastructure\DataFixtures\Factory;

use App\Domain\Model\Association;
use App\Domain\Model\Role;
use App\Domain\Model\User;
use App\Domain\ValueObject\Email;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Creates a member of an association by default, and a super admin with superAdmin().
 * The plain password is DEFAULT_PASSWORD unless the "password" attribute is given.
 *
 * @extends PersistentObjectFactory<User>
 */
final class UserFactory extends PersistentObjectFactory
{
    public const string DEFAULT_PASSWORD = '!ChangeMe!';

    public function __construct(private readonly PasswordHasherFactoryInterface $hashers)
    {
        parent::__construct();
    }

    public static function class(): string
    {
        return User::class;
    }

    public function superAdmin(): static
    {
        return $this->with(['association' => null]);
    }

    public function associationAdmin(): static
    {
        return $this->with(['role' => Role::AssociationAdmin]);
    }

    protected function defaults(): array
    {
        return [
            'association' => AssociationFactory::new(),
            'email' => new Email(self::faker()->unique()->userName().'@example.com'),
            'firstName' => self::faker()->firstName(),
            'lastName' => self::faker()->lastName(),
            'password' => self::DEFAULT_PASSWORD,
            'role' => Role::User,
        ];
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(function (array $attributes): User {
            \assert(null === $attributes['association'] || $attributes['association'] instanceof Association);
            \assert($attributes['email'] instanceof Email);
            \assert(\is_string($attributes['firstName']) && \is_string($attributes['lastName']));
            \assert(\is_string($attributes['password']));
            \assert($attributes['role'] instanceof Role);

            $hashedPassword = $this->hashers->getPasswordHasher(User::class)->hash($attributes['password']);

            if (null === $attributes['association']) {
                return User::superAdmin($attributes['email'], $attributes['firstName'], $attributes['lastName'], $hashedPassword);
            }

            return User::forAssociation(
                $attributes['association'],
                $attributes['email'],
                $attributes['firstName'],
                $attributes['lastName'],
                $hashedPassword,
                $attributes['role'],
            );
        });
    }
}
