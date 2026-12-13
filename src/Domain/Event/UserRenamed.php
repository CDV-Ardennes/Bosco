<?php
declare(strict_types=1);

namespace App\Domain\Event;

use App\Domain\Model\User;

final readonly class UserRenamed extends UserEvent
{
    public function __construct(User $user, public string $firstName, public string $lastName)
    {
        parent::__construct($user);
    }

    public function action(): string
    {
        return 'user.renamed';
    }

    public function changes(): array
    {
        return ['first_name' => $this->firstName, 'last_name' => $this->lastName];
    }
}
