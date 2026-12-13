<?php
declare(strict_types=1);

namespace App\Domain\Event;

final readonly class UserAssociationAdminRevoked extends UserEvent
{
    public function action(): string
    {
        return 'user.association_admin_revoked';
    }

    public function changes(): array
    {
        return [];
    }
}
