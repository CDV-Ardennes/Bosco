<?php
declare(strict_types=1);

namespace App\Domain\Event;

use App\Domain\Model\User;
use App\Domain\ValueObject\Email;

final readonly class UserEmailChanged extends UserEvent
{
    public function __construct(User $user, public Email $email)
    {
        parent::__construct($user);
    }

    public function action(): string
    {
        return 'user.email_changed';
    }

    public function changes(): array
    {
        return ['email' => $this->email->value];
    }
}
