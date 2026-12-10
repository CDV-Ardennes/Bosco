<?php
declare(strict_types=1);

namespace App\Domain\Model;

enum Role: string
{
    case User = 'ROLE_USER';
    case AssociationAdmin = 'ROLE_ASSOCIATION_ADMIN';
    case SuperAdmin = 'ROLE_SUPER_ADMIN';
}
