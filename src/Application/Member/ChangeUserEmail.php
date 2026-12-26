<?php
declare(strict_types=1);

namespace App\Application\Member;

use App\Domain\Model\User;
use App\Domain\Repository\UserRepository;
use App\Domain\ValueObject\Email;

/**
 * Changes the email that links a user to their Coupée account (ADR 0034). The user keeps their access tokens,
 * conversations and history. The form checks that the email is free (ADR 0009).
 */
final readonly class ChangeUserEmail
{
    public function __construct(private UserRepository $userRepository)
    {
    }

    public function __invoke(User $user, Email $email): void
    {
        $user->changeEmail($email);
        $this->userRepository->save($user);
    }
}
