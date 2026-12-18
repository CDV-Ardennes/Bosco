<?php
declare(strict_types=1);

namespace App\Infrastructure\Form;

use App\Domain\Model\Role;
use Symfony\Component\Validator\Constraints as Assert;

final class MemberRoleData
{
    /** The roles of a member of an association: a super admin has no association. */
    public const array ROLES = [Role::User, Role::AssociationAdmin];

    #[Assert\NotNull(message: 'Choose a role.')]
    public ?Role $role;

    public function __construct(?Role $role = null)
    {
        $this->role = $role;
    }
}
