<?php
declare(strict_types=1);

namespace App\Application\Chat;

/**
 * The result of a tool call, or a write that waits for the confirmation of the user.
 */
final readonly class ToolResultStep
{
    /**
     * @param array<string, mixed> $arguments
     */
    public function __construct(
        public string $toolCallId,
        public string $toolName,
        public array $arguments,
        public string $content,
        public bool $pending,
    ) {
    }
}
