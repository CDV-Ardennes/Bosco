<?php
declare(strict_types=1);

namespace App\Application\Chat;

use App\Domain\Model\Conversation;

/**
 * The model of the chatbot and the MCP tools it calls on behalf of the user of the conversation (ADR 0024).
 */
interface ChatAgent
{
    /**
     * Whether the instance has a key for the provider. With no key, the chatbot is off for everyone.
     */
    public function isConfigured(): bool;

    /**
     * Runs a turn on the history of the conversation: yields the text of the answer as it arrives, and returns what
     * the turn did. A write that needs a confirmation does not run: its step is pending.
     *
     * @return \Generator<int, string, mixed, TurnOutcome>
     */
    public function run(Conversation $conversation): \Generator;

    /**
     * Calls a tool of the MCP server on behalf of the user of the conversation, for a confirmed write.
     *
     * @param array<string, mixed> $arguments
     *
     * @return string the result for the model, or the reason of a failure
     */
    public function callTool(Conversation $conversation, string $toolName, array $arguments): string;
}
