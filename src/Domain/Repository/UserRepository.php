<?php
declare(strict_types=1);

namespace App\Domain\Repository;

use App\Domain\Exception\UserException;
use App\Domain\Model\User;
use App\Domain\ValueObject\Email;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\UserId;
use Pagerfanta\PagerfantaInterface;

interface UserRepository
{
    /**
     * @throws UserException when the user does not exist or belongs to another association
     */
    public function get(AssociationId $associationId, UserId $id): User;

    /**
     * Searches every user of the platform, super admins included: only the platform pages use it (ADR 0035).
     *
     * @throws UserException when the user does not exist
     */
    public function getById(UserId $id): User;

    /**
     * Searches every user of the platform, for the super admins (ADR 0035).
     *
     * @return PagerfantaInterface<User> by last name, first name, then email: the users without a name come last
     */
    public function search(UserSearch $search, int $page, int $maxPerPage): PagerfantaInterface;

    /**
     * The number of users of each association of the platform, for the super admins.
     *
     * @return array<string, int> by association id. An association without users is not in the list.
     */
    public function countByAssociation(): array;

    /**
     * @return list<User> by last name, first name, then email: the users without a name come last
     */
    public function listByAssociation(AssociationId $associationId): array;

    /**
     * @return list<User> the members of the association with the role AssociationAdmin
     */
    public function listAdminsByAssociation(AssociationId $associationId): array;

    /**
     * Searches every user of the platform: the email is unique across associations.
     */
    public function findByEmail(Email $email): ?User;

    public function save(User $user): void;

    public function remove(User $user): void;
}
