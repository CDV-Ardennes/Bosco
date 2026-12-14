<?php
declare(strict_types=1);

namespace App\Application\Chat;

use App\Domain\Model\ChatUsage;
use App\Domain\Model\Conversation;
use App\Domain\Repository\ChatUsageRepository;
use App\Domain\Repository\ConversationRepository;
use App\Domain\Service\TransactionRunner;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * Runs a turn of the chatbot in the worker (ADR 0024): streams the answer, then saves the tool calls, the answer and
 * the token usage. A failed turn is not retried, because its tool calls may have written already: the user sees an
 * error and can send the message again.
 */
final readonly class ChatTurnRunner
{
    /** A chunk is published when it holds this many bytes, or when this many seconds passed since the last one. */
    private const int CHUNK_BYTES = 50;
    private const float CHUNK_SECONDS = 0.1;

    public function __construct(
        private ChatAgent $chatAgent,
        private ChatStream $chatStream,
        private ConversationRepository $conversationRepository,
        private ChatUsageRepository $chatUsageRepository,
        private TransactionRunner $transactionRunner,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    public function run(Conversation $conversation): void
    {
        try {
            $outcome = $this->stream($conversation);
        } catch (\Throwable $e) {
            // The exception object is not logged: its trace holds the arguments of the calls, and so the internal token.
            $this->logger->error('The chat turn of conversation "{conversation}" failed: {error}', [
                'conversation' => (string) $conversation->id,
                'error' => $e::class.': '.$e->getMessage(),
            ]);
            $conversation->endTurn();
            $this->conversationRepository->save($conversation);
            $this->chatStream->error($conversation);

            return;
        }

        foreach ($outcome->steps as $step) {
            if ($step instanceof ToolCallsStep) {
                $conversation->addAnswer($step->content, $step->toolCalls);
            } else {
                $conversation->addToolResult($step->toolCallId, $step->toolName, $step->arguments, $step->content, $step->pending);
            }
        }
        $conversation->addAnswer($outcome->answer, [], $outcome->inputTokens, $outcome->outputTokens);
        $conversation->endTurn();

        $this->transactionRunner->run(function () use ($conversation, $outcome): void {
            $this->conversationRepository->save($conversation);
            $this->chatUsageRepository->save(ChatUsage::record($conversation, $outcome->model, $outcome->inputTokens, $outcome->outputTokens));
        });

        $this->chatStream->done($conversation);
    }

    private function stream(Conversation $conversation): TurnOutcome
    {
        $turn = $this->chatAgent->run($conversation);
        $buffer = '';
        $flushedAt = $this->now();

        foreach ($turn as $text) {
            $buffer .= $text;
            if (\strlen($buffer) >= self::CHUNK_BYTES || $this->now() - $flushedAt >= self::CHUNK_SECONDS) {
                $this->chatStream->delta($conversation, $buffer);
                $buffer = '';
                $flushedAt = $this->now();
            }
        }
        if ('' !== $buffer) {
            $this->chatStream->delta($conversation, $buffer);
        }

        return $turn->getReturn();
    }

    private function now(): float
    {
        return (float) $this->clock->now()->format('U.u');
    }
}
