<?php
declare(strict_types=1);

namespace App\Application\Member;

use App\Domain\Model\Association;
use App\Domain\Model\Role;
use App\Domain\Model\User;
use App\Domain\Repository\UserRepository;
use App\Domain\Service\MemberMailer;
use App\Domain\ValueObject\Email;
use Psr\Log\LoggerInterface;

/**
 * Adds a member to an association, then sends them the welcome email. The member has no name until their first login
 * with Coupée (ADR 0034). The form checks that the email is free (ADR 0009).
 *
 * The member is saved before the email is sent: when the email fails, the error is logged and the member stays.
 */
final readonly class AddMember
{
    public function __construct(
        private UserRepository $userRepository,
        private MemberMailer $memberMailer,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(Association $association, Email $email, Role $role): User
    {
        $member = User::forAssociation($association, $email, role: $role);
        $this->userRepository->save($member);

        try {
            $this->memberMailer->sendWelcome($member);
        } catch (\Throwable $e) {
            $this->logger->error('The welcome email of user "{id}" cannot be sent.', [
                'id' => (string) $member->id,
                'exception' => $e,
            ]);
        }

        return $member;
    }
}
