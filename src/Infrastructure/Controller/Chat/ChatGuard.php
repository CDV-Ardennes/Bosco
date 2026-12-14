<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Chat;

use App\Application\Chat\ChatAvailability;
use App\Application\Chat\ChatUnavailableReason;
use App\Domain\Model\Association;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The chat routes don't exist for an association with no chatbot: no provider key, or a quota of 0 (ADR 0024). When
 * the quota is used up, the user still reads and deletes their conversations, and a new message gets a clear refusal.
 */
final readonly class ChatGuard
{
    public function __construct(private ChatAvailability $chatAvailability)
    {
    }

    public function denyUnlessEnabled(Association $association): void
    {
        $reason = $this->chatAvailability->unavailableReason($association);
        if (ChatUnavailableReason::NotConfigured === $reason || ChatUnavailableReason::NoQuota === $reason) {
            throw new NotFoundHttpException('The chatbot is off for this association.');
        }
    }
}
