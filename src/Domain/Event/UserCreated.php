<?php
declare(strict_types=1);

namespace App\Domain\Event;

use App\Domain\Model\User;

final readonly class UserCreated extends UserEvent
{
    /** @var array<string, mixed> */
    private array $values;

    public function __construct(User $user)
    {
        parent::__construct($user);
        // The values at the time of the change, not at the time of the save.
        $this->values = [
            'email' => $this->user->email->value,
            'first_name' => $this->user->firstName,
            'last_name' => $this->user->lastName,
            'role' => $this->user->role->value,
        ];
    }

    public function action(): string
    {
        return 'user.created';
    }

    public function changes(): array
    {
        return $this->values;
    }
}
