<?php
declare(strict_types=1);

namespace App\Application\Chat;

use App\Domain\Exception\ChatException;
use App\Domain\Model\Association;
use App\Domain\Repository\ChatUsageRepository;

/**
 * The chatbot works for an association when the instance has a provider key, and the association has tokens left on
 * its prepaid quota (ADR 0024).
 */
final readonly class ChatAvailability
{
    public function __construct(
        private ChatAgent $chatAgent,
        private ChatUsageRepository $chatUsageRepository,
    ) {
    }

    public function isAvailable(Association $association): bool
    {
        return null === $this->unavailableReason($association);
    }

    /**
     * @throws ChatException
     */
    public function assertAvailable(Association $association): void
    {
        $reason = $this->unavailableReason($association);
        if (null !== $reason) {
            throw ChatUnavailableReason::QuotaReached === $reason ? ChatException::quotaReached($association->id) : ChatException::off($association->id);
        }
    }

    public function unavailableReason(Association $association): ?ChatUnavailableReason
    {
        return match (true) {
            !$this->chatAgent->isConfigured() => ChatUnavailableReason::NotConfigured,
            $association->chatTokenQuota <= 0 => ChatUnavailableReason::NoQuota,
            $this->chatUsageRepository->totalForAssociation($association->id) >= $association->chatTokenLimit() => ChatUnavailableReason::QuotaReached,
            default => null,
        };
    }
}
