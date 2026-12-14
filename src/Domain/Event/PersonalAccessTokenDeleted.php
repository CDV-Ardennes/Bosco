<?php
declare(strict_types=1);

namespace App\Domain\Event;

final readonly class PersonalAccessTokenDeleted extends LifecycleEvent
{
    public function action(): string
    {
        return 'personal_access_token.deleted';
    }
}
