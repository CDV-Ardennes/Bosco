<?php
declare(strict_types=1);

namespace App\Domain\Model;

use App\Domain\Event\EventRecorder;
use App\Domain\Event\RecordsEvents;
use App\Domain\Event\UserAssociationAdminGranted;
use App\Domain\Event\UserAssociationAdminRevoked;
use App\Domain\Event\UserCreated;
use App\Domain\Event\UserEmailChanged;
use App\Domain\Event\UserPasswordChanged;
use App\Domain\Event\UserRenamed;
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
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * A member of an association, or a super admin of the platform when it has no association.
 */
#[Entity]
#[Table(name: 'app_user')]
class User implements UserInterface, PasswordAuthenticatedUserInterface, RecordsEvents
{
    use EventRecorder;

    #[Id]
    #[Column(type: 'user_id')]
    public private(set) UserId $id;

    #[Column(type: 'email', length: 180, unique: true)]
    public private(set) Email $email;

    #[Column(length: 255)]
    public private(set) string $password;

    #[Column(length: 100)]
    public private(set) string $firstName;

    #[Column(length: 100)]
    public private(set) string $lastName;

    #[Column(length: 32, enumType: Role::class)]
    public private(set) Role $role;

    #[ManyToOne(targetEntity: Association::class)]
    #[JoinColumn(name: 'association_id', nullable: true, onDelete: 'CASCADE')]
    public private(set) ?Association $association;

    #[Column(type: 'datetime_immutable')]
    public private(set) \DateTimeImmutable $createdAt;

    #[Column(type: 'datetime_immutable')]
    public private(set) \DateTimeImmutable $updatedAt;

    private function __construct(
        Email $email,
        string $firstName,
        string $lastName,
        string $hashedPassword,
        Role $role,
        ?Association $association,
    ) {
        $this->id = UserId::create();
        $this->email = $email;
        [$this->firstName, $this->lastName] = self::validName($firstName, $lastName);
        $this->password = $hashedPassword;
        $this->role = $role;
        $this->association = $association;
        $this->createdAt = $this->updatedAt = Clock::get()->now();
        $this->record(new UserCreated($this));
    }

    public static function forAssociation(
        Association $association,
        Email $email,
        string $firstName,
        string $lastName,
        string $hashedPassword,
        Role $role = Role::User,
    ): self {
        if (Role::SuperAdmin === $role) {
            throw UserException::superAdminCannotBelongToAssociation();
        }

        return new self($email, $firstName, $lastName, $hashedPassword, $role, $association);
    }

    public static function superAdmin(Email $email, string $firstName, string $lastName, string $hashedPassword): self
    {
        return new self($email, $firstName, $lastName, $hashedPassword, Role::SuperAdmin, null);
    }

    public function rename(string $firstName, string $lastName): void
    {
        [$firstName, $lastName] = self::validName($firstName, $lastName);
        if ($firstName !== $this->firstName || $lastName !== $this->lastName) {
            $this->record(new UserRenamed($this, $firstName, $lastName));
        }
        $this->firstName = $firstName;
        $this->lastName = $lastName;
        $this->touch();
    }

    public function changeEmail(Email $email): void
    {
        if ($email->value !== $this->email->value) {
            $this->record(new UserEmailChanged($this, $email));
        }
        $this->email = $email;
        $this->touch();
    }

    public function changePassword(string $hashedPassword): void
    {
        $this->password = $hashedPassword;
        $this->record(new UserPasswordChanged($this));
        $this->touch();
    }

    public function grantAssociationAdmin(): void
    {
        $this->changeAssociationRole(Role::AssociationAdmin);
    }

    public function revokeAssociationAdmin(): void
    {
        $this->changeAssociationRole(Role::User);
    }

    public function isSuperAdmin(): bool
    {
        return Role::SuperAdmin === $this->role;
    }

    public function getRoles(): array
    {
        return [$this->role->value];
    }

    public function getUserIdentifier(): string
    {
        return $this->email->value;
    }

    public function getPassword(): string
    {
        return $this->password;
    }

    private function changeAssociationRole(Role $role): void
    {
        if (null === $this->association) {
            throw UserException::notAnAssociationMember($this->id);
        }

        if ($role !== $this->role) {
            $this->record(Role::AssociationAdmin === $role ? new UserAssociationAdminGranted($this) : new UserAssociationAdminRevoked($this));
        }
        $this->role = $role;
        $this->touch();
    }

    private function touch(): void
    {
        $this->updatedAt = Clock::get()->now();
    }

    /**
     * @return array{string, string}
     */
    private static function validName(string $firstName, string $lastName): array
    {
        $firstName = trim($firstName);
        $lastName = trim($lastName);
        if ('' === $firstName || '' === $lastName) {
            throw UserException::emptyName();
        }

        return [$firstName, $lastName];
    }
}
