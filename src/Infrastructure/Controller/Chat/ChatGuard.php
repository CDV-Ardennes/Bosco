<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Chat;

use App\Application\Chat\ChatAvailability;
use App\Application\Chat\ChatUnavailableReason;
use App\Domain\Model\Association;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * The chat routes don't exist for an association with no chatbot: no provider key, or a quota of 0 (ADR 0024). When
 * the quota is used up, the user still reads and deletes their conversations, and a new message gets a clear refusal.
 * They don't exist during an impersonation either: the conversations of the user are private (ADR 0036).
 */
final readonly class ChatGuard
{
    public function __construct(
        private ChatAvailability $chatAvailability,
        private AuthorizationCheckerInterface $authorizationChecker,
    ) {
    }

    public function denyUnlessEnabled(Association $association): void
    {
        if ($this->authorizationChecker->isGranted('IS_IMPERSONATOR')) {
            throw new NotFoundHttpException('The chatbot is off during an impersonation.');
        }

        $reason = $this->chatAvailability->unavailableReason($association);
        if (ChatUnavailableReason::NotConfigured === $reason || ChatUnavailableReason::NoQuota === $reason) {
            throw new NotFoundHttpException('The chatbot is off for this association.');
        }
    }
}
