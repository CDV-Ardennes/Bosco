<?php
declare(strict_types=1);

namespace App\Infrastructure\Form;

use App\Domain\Model\Role;
use App\Domain\ValueObject\Email;
use App\Infrastructure\Validator\UniqueEmail;
use App\Infrastructure\Validator\ValidValueObject;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A new member of an association: the email of their Coupée account and their role. Coupée gives the names at the
 * first login (ADR 0034).
 */
#[UniqueEmail]
final class MemberData
{
    #[Assert\NotBlank]
    #[ValidValueObject(Email::class)]
    public ?string $email = null;

    #[Assert\NotNull(message: 'Choose a role.')]
    public ?Role $role = Role::User;
}
