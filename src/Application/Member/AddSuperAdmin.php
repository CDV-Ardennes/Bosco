<?php
declare(strict_types=1);

namespace App\Application\Member;

use App\Domain\Model\User;
use App\Domain\Repository\UserRepository;
use App\Domain\ValueObject\Email;

/**
 * Adds a super admin of the platform, then sends them the welcome email (ADR 0035). The form checks that the email is
 * free (ADR 0009).
 */
final readonly class AddSuperAdmin
{
    public function __construct(
        private UserRepository $userRepository,
        private SendWelcomeEmail $sendWelcomeEmail,
    ) {
    }

    public function __invoke(Email $email): User
    {
        $superAdmin = User::superAdmin($email);
        $this->userRepository->save($superAdmin);
        ($this->sendWelcomeEmail)($superAdmin);

        return $superAdmin;
    }
}
