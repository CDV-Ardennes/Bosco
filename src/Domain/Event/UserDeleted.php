<?php
declare(strict_types=1);

namespace App\Domain\Event;

final readonly class UserDeleted extends LifecycleEvent
{
    public function action(): string
    {
        return 'user.deleted';
    }
}
