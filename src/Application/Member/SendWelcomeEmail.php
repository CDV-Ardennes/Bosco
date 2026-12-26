<?php
declare(strict_types=1);

namespace App\Application\Member;

use App\Domain\Model\User;
use App\Domain\Service\MemberMailer;
use Psr\Log\LoggerInterface;

/**
 * Sends the welcome email of a new user. The callers call it after the user is saved: when the email fails, the error
 * is logged and the user stays.
 */
final readonly class SendWelcomeEmail
{
    public function __construct(
        private MemberMailer $memberMailer,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(User $user): void
    {
        try {
            $this->memberMailer->sendWelcome($user);
        } catch (\Throwable $e) {
            $this->logger->error('The welcome email of user "{id}" cannot be sent.', [
                'id' => (string) $user->id,
                'exception' => $e,
            ]);
        }
    }
}
