<?php
declare(strict_types=1);

namespace App\Domain\Model;

use App\Domain\ValueObject\Id\ConversationMessageId;
use Doctrine\ORM\Mapping\Column;
use Doctrine\ORM\Mapping\Entity;
use Doctrine\ORM\Mapping\Id;
use Doctrine\ORM\Mapping\JoinColumn;
use Doctrine\ORM\Mapping\ManyToOne;
use Doctrine\ORM\Mapping\Table;
use Symfony\Component\Clock\Clock;

/**
 * A message of a conversation with the chatbot (ADR 0024): a message of the user, an answer of the assistant with the
 * tools it called, or the result of one of these tool calls. A tool result of a write that needs a confirmation is an
 * action, with a status.
 */
#[Entity]
#[Table(name: 'conversation_message')]
class ConversationMessage
{
    #[Id]
    #[Column(type: 'conversation_message_id')]
    public private(set) ConversationMessageId $id;

    #[ManyToOne(targetEntity: Conversation::class, inversedBy: 'messages')]
    #[JoinColumn(name: 'conversation_id', nullable: false, onDelete: 'CASCADE')]
    public private(set) Conversation $conversation;

    #[Column(length: 16, enumType: ConversationRole::class)]
    public private(set) ConversationRole $role;

    #[Column(type: 'text')]
    public private(set) string $content;

    /** @var list<array{id: string, name: string, arguments: array<string, mixed>}>|null the tool calls of an answer of the assistant */
    #[Column(type: 'json', nullable: true, options: ['jsonb' => true])]
    public private(set) ?array $toolCalls;

    /** The call that this tool result answers. */
    #[Column(length: 255, nullable: true)]
    public private(set) ?string $toolCallId;

    #[Column(length: 100, nullable: true)]
    public private(set) ?string $toolName;

    /** @var array<string, mixed>|null the arguments of the call, as the model sent them */
    #[Column(type: 'json', nullable: true, options: ['jsonb' => true])]
    public private(set) ?array $toolArguments;

    /** Null for a tool call that ran with no confirmation. */
    #[Column(length: 16, nullable: true, enumType: ChatActionStatus::class)]
    public private(set) ?ChatActionStatus $actionStatus;

    /** The path of the photo of a message of the user, in the PhotoStorage. */
    #[Column(length: 255, nullable: true)]
    public private(set) ?string $photoPath = null;

    /** The path of the CSV file of a message of the user, in the PhotoStorage: its normalized text (ADR 0024). */
    #[Column(length: 255, nullable: true)]
    public private(set) ?string $filePath = null;

    /** The name of the CSV file on the computer of the user. */
    #[Column(length: 255, nullable: true)]
    public private(set) ?string $fileName = null;

    /** The tokens of the turn that ended with this answer. */
    #[Column(nullable: true)]
    public private(set) ?int $inputTokens = null;

    #[Column(nullable: true)]
    public private(set) ?int $outputTokens = null;

    #[Column(type: 'datetime_immutable')]
    public private(set) \DateTimeImmutable $createdAt;

    /**
     * @param list<array{id: string, name: string, arguments: array<string, mixed>}>|null $toolCalls
     * @param array<string, mixed>|null                                                   $toolArguments
     */
    private function __construct(
        Conversation $conversation,
        ConversationRole $role,
        string $content,
        ?array $toolCalls = null,
        ?string $toolCallId = null,
        ?string $toolName = null,
        ?array $toolArguments = null,
        ?ChatActionStatus $actionStatus = null,
    ) {
        $this->id = ConversationMessageId::create();
        $this->conversation = $conversation;
        $this->role = $role;
        $this->content = $content;
        $this->toolCalls = $toolCalls;
        $this->toolCallId = $toolCallId;
        $this->toolName = $toolName;
        $this->toolArguments = $toolArguments;
        $this->actionStatus = $actionStatus;
        $this->createdAt = Clock::get()->now();
    }

    /**
     * @internal use Conversation::ask()
     */
    public static function fromUser(Conversation $conversation, string $text, ?string $photoExtension, ?string $fileName = null): self
    {
        $message = new self($conversation, ConversationRole::User, $text);
        if (null !== $photoExtension) {
            $message->photoPath = \sprintf('%s/%s.%s', $conversation->photoDirectory(), $message->id, $photoExtension);
        }
        if (null !== $fileName) {
            $message->filePath = \sprintf('%s/%s.csv', $conversation->photoDirectory(), $message->id);
            $message->fileName = $fileName;
        }

        return $message;
    }

    /**
     * @internal use Conversation::addAnswer()
     *
     * @param list<array{id: string, name: string, arguments: array<string, mixed>}> $toolCalls
     */
    public static function fromAssistant(Conversation $conversation, string $content, array $toolCalls, ?int $inputTokens = null, ?int $outputTokens = null): self
    {
        $message = new self($conversation, ConversationRole::Assistant, $content, [] === $toolCalls ? null : $toolCalls);
        $message->inputTokens = $inputTokens;
        $message->outputTokens = $outputTokens;

        return $message;
    }

    /**
     * @internal use Conversation::addToolResult()
     *
     * @param array<string, mixed> $arguments
     */
    public static function fromTool(Conversation $conversation, string $toolCallId, string $toolName, array $arguments, string $content, bool $pending): self
    {
        return new self($conversation, ConversationRole::Tool, $content, null, $toolCallId, $toolName, $arguments, $pending ? ChatActionStatus::Pending : null);
    }

    public function isPendingAction(): bool
    {
        return ChatActionStatus::Pending === $this->actionStatus;
    }

    /**
     * @internal use Conversation::confirmAction()
     */
    public function confirm(): void
    {
        $this->actionStatus = ChatActionStatus::Confirmed;
    }

    /**
     * @internal use Conversation::completeAction()
     */
    public function complete(string $result): void
    {
        $this->content = $result;
    }

    /**
     * @internal use Conversation::cancelAction()
     */
    public function cancel(string $result): void
    {
        $this->actionStatus = ChatActionStatus::Cancelled;
        $this->content = $result;
    }
}
