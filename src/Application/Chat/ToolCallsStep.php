<?php
declare(strict_types=1);

namespace App\Application\Chat;

/**
 * The model asked for tool calls, possibly after some text.
 */
final readonly class ToolCallsStep
{
    /**
     * @param list<array{id: string, name: string, arguments: array<string, mixed>}> $toolCalls
     */
    public function __construct(
        public string $content,
        public array $toolCalls,
    ) {
    }
}
