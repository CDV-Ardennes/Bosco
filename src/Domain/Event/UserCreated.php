<?php
declare(strict_types=1);

namespace App\Domain\Event;

final readonly class UserCreated extends LifecycleEvent
{
    public function action(): string
    {
        return 'user.created';
    }
}
