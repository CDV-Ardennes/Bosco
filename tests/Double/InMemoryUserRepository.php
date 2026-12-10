<?php
declare(strict_types=1);

namespace App\Tests\Double;

use App\Domain\Exception\UserException;
use App\Domain\Model\User;
use App\Domain\Repository\UserRepository;
use App\Domain\ValueObject\Email;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\UserId;

final class InMemoryUserRepository implements UserRepository
{
    /** @var array<string, User> */
    private array $users = [];

    public int $saves = 0;

    public function get(AssociationId $associationId, UserId $id): User
    {
        $user = $this->users[(string) $id] ?? null;

        if (null === $user || (string) $user->associationId !== (string) $associationId) {
            throw UserException::notFound($associationId, $id);
        }

        return $user;
    }

    public function listByAssociation(AssociationId $associationId): array
    {
        $users = array_values(array_filter(
            $this->users,
            static fn (User $user): bool => (string) $user->associationId === (string) $associationId,
        ));
        usort($users, static fn (User $a, User $b): int => [$a->lastName, $a->firstName] <=> [$b->lastName, $b->firstName]);

        return $users;
    }

    public function findByEmail(Email $email): ?User
    {
        return array_find($this->users, static fn (User $user): bool => $user->email->value === $email->value);
    }

    public function save(User $user): void
    {
        $this->users[(string) $user->id] = $user;
        ++$this->saves;
    }
}
