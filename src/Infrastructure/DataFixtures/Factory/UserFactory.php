<?php
declare(strict_types=1);

namespace App\Infrastructure\DataFixtures\Factory;

use App\Domain\Model\Association;
use App\Domain\Model\Role;
use App\Domain\Model\User;
use App\Domain\ValueObject\Email;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Creates a member of an association by default, and a super admin with superAdmin().
 *
 * @extends PersistentObjectFactory<User>
 */
final class UserFactory extends PersistentObjectFactory
{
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
            'role' => Role::User,
        ];
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(function (array $attributes): User {
            \assert(null === $attributes['association'] || $attributes['association'] instanceof Association);
            \assert($attributes['email'] instanceof Email);
            \assert((null === $attributes['firstName'] || \is_string($attributes['firstName'])) && (null === $attributes['lastName'] || \is_string($attributes['lastName'])));
            \assert($attributes['role'] instanceof Role);

            if (null === $attributes['association']) {
                return User::superAdmin($attributes['email'], $attributes['firstName'], $attributes['lastName']);
            }

            return User::forAssociation(
                $attributes['association'],
                $attributes['email'],
                $attributes['firstName'],
                $attributes['lastName'],
                $attributes['role'],
            );
        });
    }
}
