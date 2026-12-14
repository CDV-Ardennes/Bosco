<?php
declare(strict_types=1);

namespace App\Application\Chat;

/**
 * What a turn of the chatbot did: the tool calls and their results in order, the final answer, and the tokens.
 */
final readonly class TurnOutcome
{
    /**
     * @param list<ToolCallsStep|ToolResultStep> $steps
     */
    public function __construct(
        public array $steps,
        public string $answer,
        public string $model,
        public int $inputTokens,
        public int $outputTokens,
    ) {
    }
}
