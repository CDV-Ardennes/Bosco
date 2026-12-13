<?php
declare(strict_types=1);

namespace App\Domain\Event;

use App\Domain\Model\Association;
use App\Domain\Model\User;

abstract readonly class UserEvent implements DomainEvent
{
    public function __construct(public User $user)
    {
    }

    public function association(): ?Association
    {
        return $this->user->association;
    }

    public function targetType(): string
    {
        return 'user';
    }

    public function targetId(): string
    {
        return (string) $this->user->id;
    }
}
