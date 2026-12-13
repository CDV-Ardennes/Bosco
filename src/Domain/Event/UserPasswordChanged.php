<?php
declare(strict_types=1);

namespace App\Domain\Event;

/**
 * Records no data: the audit log never stores a password hash.
 */
final readonly class UserPasswordChanged extends UserEvent
{
    public function action(): string
    {
        return 'user.password_changed';
    }

    public function changes(): array
    {
        return [];
    }
}
