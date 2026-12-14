<?php
declare(strict_types=1);

namespace App\Application\Chat\Message;

/**
 * Runs a write that the user confirmed, then a turn of the chatbot that reports its result (ADR 0024).
 */
final readonly class RunConfirmedChatAction
{
    public function __construct(
        public string $conversationId,
        public string $actionId,
    ) {
    }
}
