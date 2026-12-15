<?php
declare(strict_types=1);

namespace App\Infrastructure\Ai;

use App\Application\Chat\ChatAgent;
use App\Application\Chat\ToolCallsStep;
use App\Application\Chat\ToolResultStep;
use App\Application\Chat\TurnOutcome;
use App\Domain\Model\Conversation;
use App\Domain\Model\ConversationMessage;
use App\Domain\Model\ConversationRole;
use App\Domain\Service\PhotoStorage;
use Symfony\AI\Agent\AgentInterface;
use Symfony\AI\Agent\Execution\Update\Progress;
use Symfony\AI\Agent\Toolbox\ToolResultConverter;
use Symfony\AI\Platform\Message\AssistantMessage;
use Symfony\AI\Platform\Message\Content\Image;
use Symfony\AI\Platform\Message\Message;
use Symfony\AI\Platform\Message\MessageBag;
use Symfony\AI\Platform\Message\MessageInterface;
use Symfony\AI\Platform\Message\ToolCallMessage;
use Symfony\AI\Platform\Result\MultiPartResult;
use Symfony\AI\Platform\Result\ResultInterface;
use Symfony\AI\Platform\Result\Stream\Delta\TextDelta;
use Symfony\AI\Platform\Result\TextResult;
use Symfony\AI\Platform\Result\ToolCall;
use Symfony\AI\Platform\TokenUsage\TokenUsageInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireServiceClosure;

/**
 * Runs the turns of the chatbot with the agent "assistant" of Symfony AI (config/packages/ai.yaml, ADR 0024).
 */
#[AsAlias(ChatAgent::class)]
final readonly class SymfonyAiChatAgent implements ChatAgent
{
    /**
     * @param \Closure(): AgentInterface $agent a closure, because the Mistral platform refuses an empty key: the layout
     *                                          asks isConfigured() on every page
     */
    public function __construct(
        #[AutowireServiceClosure('ai.agent.assistant')]
        private \Closure $agent,
        private ChatToolbox $chatToolbox,
        private PhotoStorage $photoStorage,
        #[Autowire('%env(MISTRAL_API_KEY)%')]
        #[\SensitiveParameter]
        private string $apiKey,
        #[Autowire('%env(AI_MODEL)%')]
        private string $model,
    ) {
    }

    public function isConfigured(): bool
    {
        return '' !== trim($this->apiKey);
    }

    public function run(Conversation $conversation): \Generator
    {
        $messages = $this->history($conversation);
        $known = array_map(spl_object_id(...), $messages->getMessages());

        $this->chatToolbox->begin($conversation);
        try {
            $execution = ($this->agent)()->call($messages, ['stream' => true]);
            foreach ($execution as $update) {
                if ($update instanceof Progress && Progress::STAGE_DELTA === $update->getStage() && $update->getPayload() instanceof TextDelta) {
                    $text = $update->getPayload()->getText();
                    // Some models stream empty deltas.
                    if ('' !== $text) {
                        yield $text;
                    }
                }
            }

            $steps = [];
            foreach ($messages->getMessages() as $message) {
                if (!\in_array(spl_object_id($message), $known, true)) {
                    $step = $this->step($message);
                    if (null !== $step) {
                        $steps[] = $step;
                    }
                }
            }

            $usage = $execution->getMetadata()->get('token_usage');

            return new TurnOutcome(
                $steps,
                self::text($execution->getResult()),
                $this->model,
                $usage instanceof TokenUsageInterface ? (int) $usage->getPromptTokens() : 0,
                $usage instanceof TokenUsageInterface ? (int) $usage->getCompletionTokens() + (int) $usage->getThinkingTokens() : 0,
            );
        } finally {
            $this->chatToolbox->reset();
        }
    }

    public function callTool(Conversation $conversation, string $toolName, array $arguments): string
    {
        $this->chatToolbox->begin($conversation);
        try {
            $result = $this->chatToolbox->executeConfirmed(new ToolCall('confirmed', $toolName, $arguments));

            return (string) new ToolResultConverter()->convert($result);
        } catch (\Throwable $e) {
            return \sprintf('Erreur : l’action a échoué (%s).', $e->getMessage());
        } finally {
            $this->chatToolbox->reset();
        }
    }

    /**
     * The messages of the conversation for the model. The system prompt comes from the configuration of the agent. Only
     * the photo of the last message of the user is sent as an image: the model reads the older ones as a photoId. In
     * the same way, only the last message of the user sends the text of its CSV file: the older files are their name.
     *
     * A text of the assistant that no message of the user follows is the request for a confirmation. It is left out:
     * the turn after the confirmation answers the result of the action, and Mistral refuses a conversation that ends
     * with a message of the assistant.
     */
    private function history(Conversation $conversation): MessageBag
    {
        $messages = new MessageBag();
        $all = $conversation->messages();
        $lastUserMessage = null;
        foreach ($all as $message) {
            if (ConversationRole::User === $message->role) {
                $lastUserMessage = $message;
            }
        }

        foreach ($all as $index => $message) {
            $answered = ConversationRole::User === ($all[$index + 1] ?? null)?->role;
            match ($message->role) {
                ConversationRole::User => $messages->add($this->userMessage($message, $message === $lastUserMessage)),
                ConversationRole::Assistant => null !== $message->toolCalls || ('' !== $message->content && $answered)
                    ? $messages->add(Message::ofAssistant(...self::assistantParts($message)))
                    : null,
                ConversationRole::Tool => $messages->add(Message::ofToolCall(
                    new ToolCall((string) $message->toolCallId, (string) $message->toolName, $message->toolArguments ?? []),
                    $message->content,
                )),
            };
        }

        return $messages;
    }

    /**
     * @param bool $latest whether the message is the last message of the user: only this one sends its photo or the
     *                     text of its file
     */
    private function userMessage(ConversationMessage $message, bool $latest): MessageInterface
    {
        if (null !== $message->filePath) {
            $text = trim(\sprintf("%s\n\n[Fichier CSV joint : %s]", $message->content, $message->fileName));

            return Message::ofUser($latest ? \sprintf("%s\n```csv\n%s```", $text, $this->readFile($message->filePath)) : $text);
        }
        if (null === $message->photoPath) {
            return Message::ofUser($message->content);
        }

        $text = trim(\sprintf("%s\n\n[Photo jointe, photoId : %s]", $message->content, $message->id));
        if (!$latest) {
            return Message::ofUser($text);
        }

        $path = $message->photoPath;
        $image = new Image(fn (): string => $this->readFile($path), $this->photoStorage->mimeType($path));

        return Message::ofUser($text, $image);
    }

    private function readFile(string $path): string
    {
        $stream = $this->photoStorage->read($path);
        try {
            return (string) stream_get_contents($stream);
        } finally {
            fclose($stream);
        }
    }

    /**
     * @return list<string|ToolCall>
     */
    private static function assistantParts(ConversationMessage $message): array
    {
        $parts = '' !== $message->content ? [$message->content] : [];
        foreach ($message->toolCalls ?? [] as $toolCall) {
            $parts[] = new ToolCall($toolCall['id'], $toolCall['name'], $toolCall['arguments']);
        }

        return $parts;
    }

    private function step(MessageInterface $message): ToolCallsStep|ToolResultStep|null
    {
        if ($message instanceof AssistantMessage && $message->hasToolCalls()) {
            return new ToolCallsStep(
                (string) $message->asText(),
                array_map(static fn (ToolCall $toolCall): array => [
                    'id' => $toolCall->getId(),
                    'name' => $toolCall->getName(),
                    'arguments' => $toolCall->getArguments(),
                ], array_values($message->getToolCalls())),
            );
        }

        if ($message instanceof ToolCallMessage) {
            $toolCall = $message->getToolCall();

            return new ToolResultStep(
                $toolCall->getId(),
                $toolCall->getName(),
                $toolCall->getArguments(),
                (string) $message->asText(),
                $this->chatToolbox->isPending($toolCall->getId()),
            );
        }

        return null;
    }

    private static function text(ResultInterface $result): string
    {
        if ($result instanceof TextResult) {
            return $result->getContent();
        }
        if ($result instanceof MultiPartResult) {
            $text = '';
            foreach ($result->getContent() as $part) {
                if ($part instanceof TextResult) {
                    $text .= $part->getContent();
                }
            }

            return $text;
        }

        return '';
    }
}
