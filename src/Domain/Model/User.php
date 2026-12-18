<?php
declare(strict_types=1);

namespace App\Domain\Model;

use App\Domain\Exception\UserException;
use App\Domain\ValueObject\Email;
use App\Domain\ValueObject\Id\UserId;
use Doctrine\ORM\Mapping\Column;
use Doctrine\ORM\Mapping\Entity;
use Doctrine\ORM\Mapping\Id;
use Doctrine\ORM\Mapping\JoinColumn;
use Doctrine\ORM\Mapping\ManyToOne;
use Doctrine\ORM\Mapping\Table;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * A member of an association, or a super admin of the platform when it has no association.
 *
 * Coupée gives the first name and the last name at each login (ADR 0034). A user added by an admin has no name until
 * their first login.
 */
#[Entity]
#[Table(name: 'app_user')]
class User implements UserInterface
{
    use Timestamps;

    public const int NAME_MAX_LENGTH = 100;

    #[Id]
    #[Column(type: 'user_id')]
    public private(set) UserId $id;

    #[Column(type: 'email', length: 180, unique: true)]
    public private(set) Email $email;

    #[Column(length: self::NAME_MAX_LENGTH, nullable: true)]
    public private(set) ?string $firstName;

    #[Column(length: self::NAME_MAX_LENGTH, nullable: true)]
    public private(set) ?string $lastName;

    #[Column(length: 32, enumType: Role::class)]
    public private(set) Role $role;

    #[ManyToOne(targetEntity: Association::class)]
    #[JoinColumn(name: 'association_id', nullable: true, onDelete: 'CASCADE')]
    public private(set) ?Association $association;

    /** The date of the last login with Coupée. Null until the first one. */
    #[Column(type: 'datetime_immutable', nullable: true)]
    public private(set) ?\DateTimeImmutable $lastLoginAt = null;

    private function __construct(
        Email $email,
        ?string $firstName,
        ?string $lastName,
        Role $role,
        ?Association $association,
    ) {
        $this->id = UserId::create();
        $this->email = $email;
        $this->firstName = self::name($firstName);
        $this->lastName = self::name($lastName);
        $this->role = $role;
        $this->association = $association;
        $this->createdAt = $this->updatedAt = Clock::get()->now();
    }

    public static function forAssociation(
        Association $association,
        Email $email,
        ?string $firstName = null,
        ?string $lastName = null,
        Role $role = Role::User,
    ): self {
        if (Role::SuperAdmin === $role) {
            throw UserException::superAdminCannotBelongToAssociation();
        }

        return new self($email, $firstName, $lastName, $role, $association);
    }

    public static function superAdmin(Email $email, ?string $firstName = null, ?string $lastName = null): self
    {
        return new self($email, $firstName, $lastName, Role::SuperAdmin, null);
    }

    /**
     * A blank name becomes null.
     */
    public function rename(?string $firstName, ?string $lastName): void
    {
        $this->firstName = self::name($firstName);
        $this->lastName = self::name($lastName);
        $this->touch();
    }

    /**
     * Records a login with Coupée, with the given_name and family_name claims. A missing or blank claim keeps the name
     * that the user already has.
     */
    public function recordLogin(?string $givenName, ?string $familyName, \DateTimeImmutable $at): void
    {
        $firstName = self::name($givenName) ?? $this->firstName;
        $lastName = self::name($familyName) ?? $this->lastName;
        if ($firstName !== $this->firstName || $lastName !== $this->lastName) {
            $this->firstName = $firstName;
            $this->lastName = $lastName;
            $this->touch();
        }
        $this->lastLoginAt = $at;
    }

    /**
     * The full name, or the email when the user has no name yet.
     */
    public function displayName(): string
    {
        $name = trim(($this->firstName ?? '').' '.($this->lastName ?? ''));

        return '' === $name ? $this->email->value : $name;
    }

    public function changeEmail(Email $email): void
    {
        $this->email = $email;
        $this->touch();
    }

    /**
     * Changes the role of a member of an association. A user can't change their own role, and the last admin of the
     * association can't become a member.
     *
     * @param int $adminCount the number of admins of the association, this user included
     */
    public function changeRole(Role $role, self $actor, int $adminCount): void
    {
        if (null === $this->association) {
            throw UserException::notAnAssociationMember($this->id);
        }
        if (Role::SuperAdmin === $role) {
            throw UserException::superAdminCannotBelongToAssociation();
        }
        if ($this->id->equals($actor->id)) {
            throw UserException::cannotChangeOwnRole();
        }
        if ($this->isLastAdmin($adminCount) && Role::AssociationAdmin !== $role) {
            throw UserException::lastAdmin();
        }

        $this->role = $role;
        $this->touch();
    }

    /**
     * Checks that the actor can remove this user: a user can't remove themself, and the last admin of the association
     * can't be removed.
     *
     * @param int $adminCount the number of admins of the association, this user included
     */
    public function assertRemovableBy(self $actor, int $adminCount): void
    {
        if ($this->id->equals($actor->id)) {
            throw UserException::cannotRemoveSelf();
        }
        if ($this->isLastAdmin($adminCount)) {
            throw UserException::lastAdmin();
        }
    }

    public function isSuperAdmin(): bool
    {
        return Role::SuperAdmin === $this->role;
    }

    public function isMemberOf(Association $association): bool
    {
        return null !== $this->association && $this->association->id->equals($association->id);
    }

    public function getRoles(): array
    {
        return [$this->role->value];
    }

    public function getUserIdentifier(): string
    {
        return $this->email->value;
    }

    private function isLastAdmin(int $adminCount): bool
    {
        return Role::AssociationAdmin === $this->role && $adminCount <= 1;
    }

    /**
     * A name longer than the column is cut: the names come from Coupée, which has no such limit.
     */
    private static function name(?string $name): ?string
    {
        $name = trim($name ?? '');

        return '' === $name ? null : mb_substr($name, 0, self::NAME_MAX_LENGTH);
    }
}
