<?php
declare(strict_types=1);

namespace App\Domain\Event;

final readonly class UserAssociationAdminGranted extends UserEvent
{
    public function action(): string
    {
        return 'user.association_admin_granted';
    }

    public function changes(): array
    {
        return [];
    }
}
