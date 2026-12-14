<?php
declare(strict_types=1);

namespace App\Application\Chat\Message;

/**
 * Runs a turn of the chatbot in the worker, after a message of the user (ADR 0024).
 */
final readonly class RunChatTurn
{
    public function __construct(public string $conversationId)
    {
    }
}
